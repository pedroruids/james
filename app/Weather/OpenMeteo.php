<?php

namespace App\Weather;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Previsão e histórico do Open-Meteo. Só saem daqui coordenadas arredondadas a uma
 * quadrícula de ~5 km: serve a mesma previsão a quem passa perto, e não diz onde começa
 * um trilho privado nem onde está uma pessoa.
 *
 * @phpstan-type Cell array{fetched_at: int, elevation: float|null, timezone: string, hourly: array<string, list<int|float|null>>, sun: array<string, array{0: int, 1: int}>}
 * @phpstan-type Rain array{fetched_at: int, time: list<int>, precipitation: list<float|null>, weather_code: list<int|null>}
 */
class OpenMeteo
{
    /** Dias de previsão, com o de hoje. */
    public const DAYS = 16;

    private const HOURLY = [
        'temperature_2m', 'apparent_temperature', 'precipitation', 'precipitation_probability',
        'weather_code', 'wind_speed_10m', 'wind_direction_10m', 'wind_gusts_10m',
    ];

    /** Quadrícula: 20 por grau. */
    private const PER_DEGREE = 20;

    private const FRESH_S = 2 * 3600;

    /** Sem resposta, uma previsão com menos de um dia ainda serve. */
    private const STALE_S = 24 * 3600;

    private const RAIN_FRESH_S = 10 * 60;

    private const BATCH = 40;

    /** Depois de uma falha não se insiste durante este tempo: as páginas não ficam à espera. */
    private const PAUSE_S = 300;

    private const PAUSED = 'weather:paused';

    public function __construct(
        private readonly string $forecastUrl,
        private readonly string $archiveUrl,
        private readonly ?string $key,
        private readonly int $dailyLimit,
    ) {}

    public static function cell(float $lat, float $lon): string
    {
        return sprintf('%.2f,%.2f', round($lat * self::PER_DEGREE) / self::PER_DEGREE + 0.0, round($lon * self::PER_DEGREE) / self::PER_DEGREE + 0.0);
    }

    /**
     * Previsão de cada quadrícula; faltam as que não se conseguiram saber.
     *
     * @param  list<string>  $cells  de `cell()`
     * @return array<string, Cell>
     */
    public function forecast(array $cells): array
    {
        return $this->cached('forecast', $cells, self::FRESH_S, self::STALE_S, fn (array $missing) => $this->locations([
            ...$this->coordinates($missing),
            'hourly' => implode(',', self::HOURLY),
            'daily' => 'sunrise,sunset',
            'forecast_days' => self::DAYS,
        ], count($missing)), $this->toCell(...));
    }

    /**
     * Chuva de 15 em 15 minutos, nas próximas horas.
     *
     * @param  list<string>  $cells
     * @return array<string, Rain>
     */
    public function rain(array $cells): array
    {
        return $this->cached('rain', $cells, self::RAIN_FRESH_S, self::RAIN_FRESH_S, fn (array $missing) => $this->locations([
            ...$this->coordinates($missing),
            'minutely_15' => 'precipitation,weather_code',
            'forecast_minutely_15' => 20,
        ], count($missing)), fn (array $location) => [
            'fetched_at' => now()->getTimestamp(),
            'time' => $location['minutely_15']['time'],
            'precipitation' => $location['minutely_15']['precipitation'],
            'weather_code' => $location['minutely_15']['weather_code'],
        ]);
    }

    /**
     * Valores diários de vários anos num ponto, para o tempo habitual. Um pedido destes
     * conta por muitos (um por cada duas semanas).
     *
     * @return array{time: list<string>, temperature_2m_max: list<float|null>, temperature_2m_min: list<float|null>, precipitation_sum: list<float|null>}|null
     */
    public function history(float $lat, float $lon, ?float $elevation, int $fromYear, int $toYear): ?array
    {
        $response = $this->get($this->archiveUrl, array_filter([
            'latitude' => $lat,
            'longitude' => $lon,
            'elevation' => $elevation,
            'start_date' => "{$fromYear}-01-01",
            'end_date' => "{$toYear}-12-31",
            'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_sum',
            'timezone' => 'auto',
        ], fn (mixed $v) => $v !== null), (int) ceil(($toYear - $fromYear + 1) * 26.1), 60);

        return $response?->json('daily');
    }

    /**
     * @template T of array{fetched_at: int}
     *
     * @param  list<string>  $cells
     * @param  callable(list<string>): (list<array<string, mixed>>|null)  $fetch
     * @param  callable(array<string, mixed>): T  $convert
     * @return array<string, T>
     */
    private function cached(string $kind, array $cells, int $fresh, int $stale, callable $fetch, callable $convert): array
    {
        $found = [];
        $missing = [];

        foreach (array_values(array_unique($cells)) as $cell) {
            $known = Cache::get("weather:{$kind}:{$cell}");
            if ($known !== null) {
                $found[$cell] = $known;
            }
            if ($known === null || $known['fetched_at'] < now()->getTimestamp() - $fresh) {
                $missing[] = $cell;
            }
        }

        foreach (array_chunk($missing, self::BATCH) as $batch) {
            $locations = $fetch($batch);
            if ($locations === null || count($locations) !== count($batch)) {
                break;
            }

            foreach ($batch as $i => $cell) {
                $found[$cell] = $convert($locations[$i]);
                Cache::put("weather:{$kind}:{$cell}", $found[$cell], $stale);
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $location
     * @return Cell
     */
    private function toCell(array $location): array
    {
        $sun = [];
        foreach ($location['daily']['sunrise'] as $i => $rise) {
            // As horas são unix; o dia é o do sítio.
            $sun[gmdate('Y-m-d', $rise + $location['utc_offset_seconds'])] = [$rise, $location['daily']['sunset'][$i]];
        }

        return [
            'fetched_at' => now()->getTimestamp(),
            'elevation' => isset($location['elevation']) ? (float) $location['elevation'] : null,
            'timezone' => $location['timezone'],
            'hourly' => $location['hourly'],
            'sun' => $sun,
        ];
    }

    /**
     * @param  list<string>  $cells
     * @return array{latitude: string, longitude: string}
     */
    private function coordinates(array $cells): array
    {
        $pairs = array_map(fn (string $cell) => explode(',', $cell), $cells);

        return ['latitude' => implode(',', array_column($pairs, 0)), 'longitude' => implode(',', array_column($pairs, 1))];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>|null
     */
    private function locations(array $query, int $cost): ?array
    {
        $json = $this->get($this->forecastUrl, [...$query, 'timezone' => 'auto', 'timeformat' => 'unixtime'], $cost, 8)?->json();

        // Com um só ponto vem o objeto, e não uma lista.
        return is_array($json) ? (array_is_list($json) ? $json : [$json]) : null;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function get(string $url, array $query, int $cost, int $timeout): ?Response
    {
        if (Cache::has(self::PAUSED) || ! $this->withinLimit($cost)) {
            return null;
        }

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(4)
                ->withUserAgent('james/1.0 (plataforma de trilhos)')
                ->get($url, [...$query, ...($this->key === null ? [] : ['apikey' => $this->key])]);

            if ($response->successful() && $response->json() !== null) {
                return $response;
            }

            // Sem o endereço, que leva coordenadas e pode levar a chave.
            Log::warning('Open-Meteo sem resposta', ['status' => $response->status(), 'reason' => $response->json('reason')]);
        } catch (Throwable $e) {
            Log::warning('Open-Meteo sem resposta', ['error' => $e::class]);
        }

        Cache::put(self::PAUSED, true, self::PAUSE_S);

        return null;
    }

    /** O plano grátis tem um máximo de pedidos por dia, e cada ponto conta. */
    private function withinLimit(int $cost): bool
    {
        $key = 'weather:calls:'.now('UTC')->toDateString();
        Cache::add($key, 0, 2 * 86400);

        return (int) Cache::increment($key, $cost) <= $this->dailyLimit;
    }
}
