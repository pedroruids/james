<?php

namespace App\Terrain;

use RuntimeException;

/**
 * Leitor mínimo de GeoTIFF em mosaico (Cloud Optimized GeoTIFF) com
 * valores float32, como os do Copernicus DEM: só o necessário para ler a
 * altitude de um píxel, sem dependências externas.
 *
 * @phpstan-type Header array{
 *     width: int,
 *     height: int,
 *     tile_width: int,
 *     tile_height: int,
 *     compression: int,
 *     predictor: int,
 *     origin_x: float,
 *     origin_y: float,
 *     scale_x: float,
 *     scale_y: float,
 *     pixel_is_point: bool,
 *     tile_offsets: list<int>,
 *     tile_byte_counts: list<int>,
 * }
 */
class GeoTiff
{
    private const TAG_WIDTH = 256;

    private const TAG_HEIGHT = 257;

    private const TAG_BITS = 258;

    private const TAG_COMPRESSION = 259;

    private const TAG_PREDICTOR = 317;

    private const TAG_TILE_WIDTH = 322;

    private const TAG_TILE_HEIGHT = 323;

    private const TAG_TILE_OFFSETS = 324;

    private const TAG_TILE_BYTE_COUNTS = 325;

    private const TAG_SAMPLE_FORMAT = 339;

    private const TAG_PIXEL_SCALE = 33550;

    private const TAG_TIEPOINT = 33922;

    private const TAG_GEO_KEYS = 34735;

    private const GEO_KEY_RASTER_TYPE = 1025;

    /**
     * Lê o primeiro IFD (resolução máxima). Lança exceção se faltarem bytes:
     * quem chama pode pedir mais (`requiredBytes`).
     *
     * @return Header
     */
    public static function parseHeader(string $bytes): array
    {
        if (strlen($bytes) < 8) {
            throw new RuntimeException('GeoTIFF incompleto.');
        }

        $order = substr($bytes, 0, 2);
        if ($order !== 'II') {
            throw new RuntimeException('Só GeoTIFF little-endian é suportado.');
        }
        if (self::u16($bytes, 2) !== 42) {
            throw new RuntimeException('Não é um TIFF clássico.');
        }

        $ifd = self::u32($bytes, 4);
        $count = self::u16($bytes, $ifd);
        $tags = [];

        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            $tag = self::u16($bytes, $entry);
            $type = self::u16($bytes, $entry + 2);
            $n = self::u32($bytes, $entry + 4);
            $tags[$tag] = self::values($bytes, $type, $n, $entry + 8);
        }

        foreach ([self::TAG_WIDTH, self::TAG_HEIGHT, self::TAG_TILE_WIDTH, self::TAG_TILE_HEIGHT, self::TAG_TILE_OFFSETS, self::TAG_TILE_BYTE_COUNTS, self::TAG_PIXEL_SCALE, self::TAG_TIEPOINT] as $required) {
            if (! isset($tags[$required])) {
                throw new RuntimeException("GeoTIFF sem a etiqueta {$required} (tem de ser em mosaico e georreferenciado).");
            }
        }

        if ((int) ($tags[self::TAG_BITS][0] ?? 32) !== 32 || (int) ($tags[self::TAG_SAMPLE_FORMAT][0] ?? 3) !== 3) {
            throw new RuntimeException('Só GeoTIFF com valores float32 é suportado.');
        }

        $rasterType = 1;
        $keys = $tags[self::TAG_GEO_KEYS] ?? [];
        for ($k = 4; $k + 3 < count($keys); $k += 4) {
            if ((int) $keys[$k] === self::GEO_KEY_RASTER_TYPE) {
                $rasterType = (int) $keys[$k + 3];
            }
        }

        $tie = $tags[self::TAG_TIEPOINT];
        $scale = $tags[self::TAG_PIXEL_SCALE];

        return [
            'width' => (int) $tags[self::TAG_WIDTH][0],
            'height' => (int) $tags[self::TAG_HEIGHT][0],
            'tile_width' => (int) $tags[self::TAG_TILE_WIDTH][0],
            'tile_height' => (int) $tags[self::TAG_TILE_HEIGHT][0],
            'compression' => (int) ($tags[self::TAG_COMPRESSION][0] ?? 1),
            'predictor' => (int) ($tags[self::TAG_PREDICTOR][0] ?? 1),
            // Canto do píxel (0,0) segundo o tiepoint (i, j, k, x, y, z).
            'origin_x' => (float) $tie[3] - (float) $tie[0] * (float) $scale[0],
            'origin_y' => (float) $tie[4] + (float) $tie[1] * (float) $scale[1],
            'scale_x' => (float) $scale[0],
            'scale_y' => (float) $scale[1],
            'pixel_is_point' => $rasterType === 2,
            'tile_offsets' => array_map('intval', $tags[self::TAG_TILE_OFFSETS]),
            'tile_byte_counts' => array_map('intval', $tags[self::TAG_TILE_BYTE_COUNTS]),
        ];
    }

    /**
     * Descomprime um mosaico e devolve os valores como float32 little-endian
     * (4 bytes por píxel, linha a linha).
     *
     * @param  Header  $header
     */
    public static function decodeTile(string $data, array $header): string
    {
        $raw = match ($header['compression']) {
            1 => $data,
            8, 32946 => self::inflate($data),
            default => throw new RuntimeException("Compressão TIFF {$header['compression']} não suportada."),
        };

        $width = $header['tile_width'];
        $height = $header['tile_height'];
        $rowBytes = $width * 4;

        if (strlen($raw) < $rowBytes * $height) {
            throw new RuntimeException('Mosaico TIFF incompleto.');
        }

        if ($header['predictor'] === 1) {
            return substr($raw, 0, $rowBytes * $height);
        }

        if ($header['predictor'] !== 3) {
            throw new RuntimeException("Preditor TIFF {$header['predictor']} não suportado.");
        }

        // Preditor de vírgula flutuante: diferenças byte a byte em cada linha,
        // com os bytes de cada valor separados em planos (mais significativo primeiro).
        $out = '';
        for ($row = 0; $row < $height; $row++) {
            $bytes = array_values(unpack('C*', substr($raw, $row * $rowBytes, $rowBytes)) ?: []);
            for ($i = 1; $i < $rowBytes; $i++) {
                $bytes[$i] = ($bytes[$i] + $bytes[$i - 1]) & 0xFF;
            }

            $line = '';
            for ($x = 0; $x < $width; $x++) {
                // Os planos dão o float em big-endian; guardamos em little-endian.
                $line .= chr($bytes[3 * $width + $x]).chr($bytes[2 * $width + $x]).chr($bytes[$width + $x]).chr($bytes[$x]);
            }
            $out .= $line;
        }

        return $out;
    }

    private static function inflate(string $data): string
    {
        $raw = @gzuncompress($data);
        if ($raw === false) {
            $raw = @gzinflate($data);
        }
        if ($raw === false) {
            throw new RuntimeException('Mosaico TIFF com compressão inválida.');
        }

        return $raw;
    }

    /**
     * @return list<int|float|string>
     */
    private static function values(string $bytes, int $type, int $count, int $entryValue): array
    {
        $size = match ($type) {
            1, 2, 6, 7 => 1,
            3, 8 => 2,
            4, 9, 11 => 4,
            5, 10, 12, 16, 17 => 8,
            default => throw new RuntimeException("Tipo TIFF {$type} desconhecido."),
        };

        $total = $size * $count;
        $offset = $total <= 4 ? $entryValue : self::u32($bytes, $entryValue);

        if ($offset + $total > strlen($bytes)) {
            throw new RuntimeException('GeoTIFF incompleto: faltam bytes do cabeçalho.');
        }

        $chunk = substr($bytes, $offset, $total);

        if ($type === 2) {
            return [rtrim($chunk, "\0")];
        }

        $format = match ($type) {
            1, 7 => 'C',
            6 => 'c',
            3 => 'v',
            8 => 's',
            4 => 'V',
            9 => 'l',
            11 => 'g',
            12 => 'e',
            16 => 'P',
            17 => 'q',
            default => null, // racionais e outros: não precisamos deles
        };

        if ($format === null) {
            return [];
        }

        /** @var list<int|float> $values */
        $values = array_values(unpack($format.$count, $chunk) ?: []);

        return $values;
    }

    private static function u16(string $bytes, int $offset): int
    {
        if ($offset + 2 > strlen($bytes)) {
            throw new RuntimeException('GeoTIFF incompleto: faltam bytes do cabeçalho.');
        }

        $value = unpack('v', $bytes, $offset);
        if ($value === false) {
            throw new RuntimeException('GeoTIFF incompleto: faltam bytes do cabeçalho.');
        }

        return (int) $value[1];
    }

    private static function u32(string $bytes, int $offset): int
    {
        if ($offset + 4 > strlen($bytes)) {
            throw new RuntimeException('GeoTIFF incompleto: faltam bytes do cabeçalho.');
        }

        $value = unpack('V', $bytes, $offset);
        if ($value === false) {
            throw new RuntimeException('GeoTIFF incompleto: faltam bytes do cabeçalho.');
        }

        return (int) $value[1];
    }
}
