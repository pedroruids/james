<?php

namespace App\Terrain;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Altitude a partir do Copernicus DEM GLO-30 (30 m), lido diretamente dos
 * Cloud Optimized GeoTIFF públicos (um ficheiro por grau de latitude/longitude).
 * Só se descarregam os mosaicos de 1024×1024 píxeis que fazem falta, e ficam
 * guardados em disco já descomprimidos.
 *
 * @phpstan-import-type Header from GeoTiff
 */
class CopernicusDem implements ElevationProvider
{
    /** Bytes do início do ficheiro onde está o cabeçalho (IFD e tabelas). */
    private const HEADER_BYTES = 65536;

    /** Valores abaixo disto são "sem dados". */
    private const NO_DATA_BELOW = -1000.0;

    /** @var array<string, Header|false> */
    private array $headers = [];

    /** @var array<string, string|false> */
    private array $tiles = [];

    public function __construct(
        private readonly string $baseUrl,
        private readonly Filesystem $cache,
        private readonly int $timeout = 30,
    ) {}

    public function elevations(array $points): array
    {
        return array_map(fn (array $p) => $this->elevation((float) $p[0], (float) $p[1]), $points);
    }

    public function elevation(float $lon, float $lat): ?float
    {
        $name = self::fileName($lon, $lat);
        $header = $this->header($name);

        if ($header === null) {
            return null;
        }

        // Posição em píxeis (com o centro do píxel em .0 quando PixelIsPoint).
        $x = ($lon - $header['origin_x']) / $header['scale_x'];
        $y = ($header['origin_y'] - $lat) / $header['scale_y'];
        if (! $header['pixel_is_point']) {
            $x -= 0.5;
            $y -= 0.5;
        }

        $x = max(0.0, min($header['width'] - 1.0, $x));
        $y = max(0.0, min($header['height'] - 1.0, $y));

        $x0 = (int) floor($x);
        $y0 = (int) floor($y);
        $x1 = min($x0 + 1, $header['width'] - 1);
        $y1 = min($y0 + 1, $header['height'] - 1);
        $fx = $x - $x0;
        $fy = $y - $y0;

        $values = [
            [$this->pixel($name, $header, $x0, $y0), (1 - $fx) * (1 - $fy)],
            [$this->pixel($name, $header, $x1, $y0), $fx * (1 - $fy)],
            [$this->pixel($name, $header, $x0, $y1), (1 - $fx) * $fy],
            [$this->pixel($name, $header, $x1, $y1), $fx * $fy],
        ];

        // Interpolação bilinear, ignorando vizinhos sem dados.
        $sum = 0.0;
        $weight = 0.0;
        foreach ($values as [$value, $w]) {
            if ($value !== null) {
                $sum += $value * $w;
                $weight += $w;
            }
        }

        return $weight > 0 ? round($sum / $weight, 1) : null;
    }

    /**
     * Nome do ficheiro do grau que contém o ponto, por exemplo
     * Copernicus_DSM_COG_10_N41_00_W009_00_DEM.
     */
    public static function fileName(float $lon, float $lat): string
    {
        $latFloor = (int) floor($lat);
        $lonFloor = (int) floor($lon);

        return sprintf(
            'Copernicus_DSM_COG_10_%s%02d_00_%s%03d_00_DEM',
            $latFloor >= 0 ? 'N' : 'S',
            abs($latFloor),
            $lonFloor >= 0 ? 'E' : 'W',
            abs($lonFloor),
        );
    }

    /**
     * @param  Header  $header
     */
    private function pixel(string $name, array $header, int $x, int $y): ?float
    {
        $tx = intdiv($x, $header['tile_width']);
        $ty = intdiv($y, $header['tile_height']);
        $tilesAcross = (int) ceil($header['width'] / $header['tile_width']);
        $index = $ty * $tilesAcross + $tx;

        $tile = $this->tile($name, $header, $index);
        if ($tile === null) {
            return null;
        }

        $offset = (($y % $header['tile_height']) * $header['tile_width'] + ($x % $header['tile_width'])) * 4;
        $unpacked = unpack('g', $tile, $offset);
        if ($unpacked === false) {
            return null;
        }
        $value = (float) $unpacked[1];

        return is_nan($value) || $value < self::NO_DATA_BELOW ? null : $value;
    }

    /**
     * @return Header|null
     */
    private function header(string $name): ?array
    {
        if (array_key_exists($name, $this->headers)) {
            return $this->headers[$name] ?: null;
        }

        $path = "dem/{$name}/header.json";

        try {
            if ($this->cache->exists($path)) {
                /** @var Header|false $header */
                $header = json_decode((string) $this->cache->get($path), true) ?: false;
            } else {
                $header = $this->fetchHeader($name);
                $this->cache->put($path, json_encode($header) ?: 'false');
            }
        } catch (Throwable $e) {
            Log::warning('Copernicus DEM: cabeçalho indisponível', ['file' => $name, 'error' => $e->getMessage()]);
            // Não guardamos o erro em disco: pode ser só uma falha de rede.
            $header = false;
        }

        $this->headers[$name] = $header;

        return $header ?: null;
    }

    /**
     * @return Header|false false quando o ficheiro não existe (mar).
     */
    private function fetchHeader(string $name): array|false
    {
        $bytes = self::HEADER_BYTES;

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $response = Http::timeout($this->timeout)
                ->withHeaders(['Range' => 'bytes=0-'.($bytes - 1)])
                ->get($this->url($name));

            if ($response->status() === 404 || $response->status() === 403) {
                return false;
            }
            if (! $response->successful()) {
                throw new RuntimeException("HTTP {$response->status()}");
            }

            try {
                return GeoTiff::parseHeader($response->body());
            } catch (RuntimeException $e) {
                if (! str_contains($e->getMessage(), 'faltam bytes') || strlen($response->body()) < $bytes) {
                    throw $e;
                }
                $bytes *= 4;
            }
        }

        throw new RuntimeException('Cabeçalho do GeoTIFF demasiado grande.');
    }

    /**
     * @param  Header  $header
     */
    private function tile(string $name, array $header, int $index): ?string
    {
        $key = "{$name}/{$index}";
        if (array_key_exists($key, $this->tiles)) {
            return $this->tiles[$key] ?: null;
        }

        $path = "dem/{$name}/{$index}.f32";

        try {
            if ($this->cache->exists($path)) {
                $tile = (string) $this->cache->get($path);
            } else {
                $offset = $header['tile_offsets'][$index] ?? null;
                $length = $header['tile_byte_counts'][$index] ?? 0;
                if ($offset === null || $length === 0) {
                    $tile = false;
                } else {
                    $response = Http::timeout($this->timeout)
                        ->withHeaders(['Range' => 'bytes='.$offset.'-'.($offset + $length - 1)])
                        ->get($this->url($name))
                        ->throw();
                    $tile = GeoTiff::decodeTile($response->body(), $header);
                    $this->cache->put($path, $tile);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Copernicus DEM: mosaico indisponível', ['file' => $name, 'tile' => $index, 'error' => $e->getMessage()]);
            $tile = false;
        }

        $this->tiles[$key] = $tile;

        return $tile ?: null;
    }

    private function url(string $name): string
    {
        return rtrim($this->baseUrl, '/')."/{$name}/{$name}.tif";
    }
}
