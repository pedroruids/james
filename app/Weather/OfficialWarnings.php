<?php

namespace App\Weather;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Lê os avisos oficiais e guarda-os com a zona a que dizem respeito: os do IPMA por
 * distrito, o risco de incêndio (também do IPMA) por município, e os da AEMET com o
 * polígono que trazem. Cada fonte é trocada por inteiro; se uma falhar, fica o que havia,
 * que caduca pelas próprias datas.
 *
 * @phpstan-type Warning array{kind: Kind, level: string, text: string|null, starts_at: CarbonImmutable, ends_at: CarbonImmutable}
 */
class OfficialWarnings
{
    public const IPMA = 'ipma';

    public const IPMA_FIRE = 'ipma-fire';

    public const AEMET = 'aemet';

    public const SOURCES = [self::IPMA, self::IPMA_FIRE, self::AEMET];

    public const LEVELS = ['yellow', 'orange', 'red'];

    /** Classes do risco de incêndio a partir das quais se avisa: muito elevado e máximo. */
    private const FIRE_LEVELS = [4 => 'orange', 5 => 'red'];

    private const AEMET_LEVELS = ['amarillo' => 'yellow', 'naranja' => 'orange', 'rojo' => 'red'];

    private const MAX_BYTES = 20_000_000;

    public function __construct(private readonly string $ipmaUrl, private readonly string $aemetUrl) {}

    /**
     * @return array<string, int|null> avisos guardados por fonte; null se não respondeu
     */
    public function refresh(): array
    {
        $counts = [];

        foreach (self::SOURCES as $source) {
            try {
                $counts[$source] = match ($source) {
                    self::IPMA => $this->ipma(),
                    self::IPMA_FIRE => $this->fire(),
                    self::AEMET => $this->aemet(),
                };
            } catch (Throwable $e) {
                Log::warning('Avisos do tempo por ler', ['source' => $source, 'error' => $e->getMessage()]);
                $counts[$source] = null;
            }
        }

        return $counts;
    }

    private function ipma(): int
    {
        $rows = [];

        foreach ($this->json('/open-data/forecast/warnings/warnings_www.json') as $warning) {
            $kind = Kind::fromIpma($warning['awarenessTypeName']);
            if ($kind === null || ! in_array($warning['awarenessLevelID'], self::LEVELS, true)) {
                continue;
            }

            $rows[] = [
                [
                    'kind' => $kind,
                    'level' => $warning['awarenessLevelID'],
                    'text' => trim($warning['text']) ?: null,
                    // Hora de Portugal continental, sem fuso.
                    'starts_at' => CarbonImmutable::parse($warning['startTime'], 'Europe/Lisbon'),
                    'ends_at' => CarbonImmutable::parse($warning['endTime'], 'Europe/Lisbon'),
                ],
                $warning['idAreaAviso'],
            ];
        }

        return $this->replace(self::IPMA, function () use ($rows) {
            foreach ($rows as [$warning, $area]) {
                // Um registo por município: junta-se o distrito sem ter de unir polígonos.
                $this->insertForMunicipalities(self::IPMA, $warning, 'area', $area);
            }

            return count($rows);
        });
    }

    private function fire(): int
    {
        $rows = [];

        for ($day = 0; $day <= 2; $day++) {
            $data = $this->json("/open-data/forecast/meteorology/rcm/rcm-d{$day}.json");
            $date = CarbonImmutable::parse($data['dataPrev'], 'Europe/Lisbon')->startOfDay();

            foreach ($data['local'] as $dico => $place) {
                $level = self::FIRE_LEVELS[(int) $place['data']['rcm']] ?? null;
                if ($level !== null) {
                    // As datas vêm de ficheiros diferentes: o mais recente vale.
                    $rows["{$dico}:{$date->toDateString()}"] = [[
                        'kind' => Kind::Fire,
                        'level' => $level,
                        'text' => $level === 'red' ? 'Risco máximo de incêndio rural.' : 'Risco muito elevado de incêndio rural.',
                        'starts_at' => $date,
                        'ends_at' => $date->endOfDay(),
                    ], (string) $dico];
                }
            }
        }

        return $this->replace(self::IPMA_FIRE, function () use ($rows) {
            foreach ($rows as [$warning, $dico]) {
                $this->insertForMunicipalities(self::IPMA_FIRE, $warning, 'dico', $dico);
            }

            return count($rows);
        });
    }

    private function aemet(): int
    {
        $feed = $this->xml($this->body($this->aemetUrl));
        $archive = null;
        foreach ($feed->entry as $entry) {
            $url = (string) $entry->link['href'];
            // O primeiro ficheiro traz todos os avisos em vigor.
            if (str_ends_with($url, '.tar.gz')) {
                $archive = $url;
                break;
            }
        }

        if ($archive === null || parse_url($archive, PHP_URL_SCHEME) !== 'https'
            || parse_url($archive, PHP_URL_HOST) !== parse_url($this->aemetUrl, PHP_URL_HOST)) {
            throw new RuntimeException('A AEMET não indicou o ficheiro com todos os avisos.');
        }

        $rows = [];
        foreach ($this->untar($this->body($archive)) as $file) {
            array_push($rows, ...$this->cap($this->xml($file)));
        }

        return $this->replace(self::AEMET, function () use ($rows) {
            foreach ($rows as [$warning, $area, $polygon]) {
                DB::insert(<<<'SQL'
                    INSERT INTO weather_warnings (source, kind, level, area, text, starts_at, ends_at, geom)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_GeomFromText(?, 4326)), 3)))
                    SQL, [self::AEMET, ...$this->values($warning, $area), $polygon]);
            }

            return count($rows);
        });
    }

    /**
     * Os avisos de uma mensagem CAP, só em espanhol (a informação repete-se em inglês).
     *
     * @return list<array{0: Warning, 1: string, 2: string}> aviso, zona e polígono em WKT
     */
    private function cap(SimpleXMLElement $alert): array
    {
        $rows = [];

        foreach ($alert->info as $info) {
            if (! str_starts_with((string) $info->language, 'es')) {
                continue;
            }

            $values = [];
            foreach ([$info->eventCode, $info->parameter] as $group) {
                foreach ($group as $pair) {
                    $values[(string) $pair->valueName] = (string) $pair->value;
                }
            }

            $kind = Kind::fromAemet(explode(';', $values['AEMET-Meteoalerta fenomeno'] ?? '')[0]);
            $level = self::AEMET_LEVELS[$values['AEMET-Meteoalerta nivel'] ?? ''] ?? null;
            if ($kind === null || $level === null) {
                continue;
            }

            foreach ($info->area as $area) {
                foreach ($area->polygon as $polygon) {
                    $wkt = self::wkt((string) $polygon);
                    if ($wkt !== null) {
                        $rows[] = [[
                            'kind' => $kind,
                            'level' => $level,
                            'text' => trim((string) $info->description) ?: null,
                            'starts_at' => CarbonImmutable::parse((string) $info->onset),
                            'ends_at' => CarbonImmutable::parse((string) $info->expires),
                        ], (string) $area->areaDesc, $wkt];
                    }
                }
            }
        }

        return $rows;
    }

    /** "lat,lon lat,lon ..." do CAP para WKT, que é ao contrário. */
    private static function wkt(string $polygon): ?string
    {
        $points = [];
        foreach (preg_split('/\s+/', trim($polygon)) ?: [] as $pair) {
            if (preg_match('/^(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', $pair, $m) !== 1) {
                return null;
            }
            $points[] = "{$m[2]} {$m[1]}";
        }

        if (count($points) < 4) {
            return null;
        }
        if ($points[0] !== $points[count($points) - 1]) {
            $points[] = $points[0];
        }

        return 'POLYGON(('.implode(',', $points).'))';
    }

    /**
     * @param  Warning  $warning
     */
    private function insertForMunicipalities(string $source, array $warning, string $column, string $value): void
    {
        DB::insert(<<<SQL
            INSERT INTO weather_warnings (source, kind, level, area, text, starts_at, ends_at, geom)
            SELECT ?, ?, ?, name, ?, ?, ?, geom FROM municipalities WHERE {$column} = ?
            SQL, [
            $source, $warning['kind']->value, $warning['level'], $warning['text'],
            $warning['starts_at']->toIso8601String(), $warning['ends_at']->toIso8601String(), $value,
        ]);
    }

    /**
     * @param  Warning  $warning
     * @return list<string|null>
     */
    private function values(array $warning, string $area): array
    {
        return [
            $warning['kind']->value, $warning['level'], $area, $warning['text'],
            $warning['starts_at']->toIso8601String(), $warning['ends_at']->toIso8601String(),
        ];
    }

    /**
     * @param  callable(): int  $insert
     */
    private function replace(string $source, callable $insert): int
    {
        return DB::transaction(function () use ($source, $insert) {
            DB::table('weather_warnings')->where('source', $source)->delete();

            return $insert();
        });
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(string $path): array
    {
        $json = json_decode($this->body($this->ipmaUrl.$path), true, flags: JSON_THROW_ON_ERROR);

        return is_array($json) ? $json : throw new RuntimeException('O IPMA respondeu outra coisa.');
    }

    private function body(string $url): string
    {
        return Http::timeout(30)
            ->connectTimeout(10)
            ->retry(2, 2000)
            ->withUserAgent('james/1.0 (plataforma de trilhos)')
            ->get($url)
            ->throw()
            ->body();
    }

    private function xml(string $body): SimpleXMLElement
    {
        // Sem rede e sem entidades: o ficheiro vem de fora.
        return new SimpleXMLElement($body, LIBXML_NONET);
    }

    /**
     * Os ficheiros de um .tar.gz, sem os escrever em disco.
     *
     * @return iterable<string>
     */
    private function untar(string $archive): iterable
    {
        $tar = @gzdecode($archive, self::MAX_BYTES);
        if ($tar === false) {
            throw new RuntimeException('O ficheiro de avisos da AEMET não abre.');
        }

        for ($at = 0; $at + 512 <= strlen($tar) && $tar[$at] !== "\0"; $at += 512 + (int) (ceil($size / 512) * 512)) {
            $size = (int) octdec(trim(substr($tar, $at + 124, 12), " \0"));

            if (in_array($tar[$at + 156], ['0', "\0"], true) && str_ends_with(rtrim(substr($tar, $at, 100), "\0"), '.xml')) {
                yield substr($tar, $at + 512, $size);
            }
        }
    }
}
