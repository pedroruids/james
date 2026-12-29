<?php

namespace App\Weather;

use App\Enums\TravelMode;
use App\Models\Track;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O tempo num dia de caminho: o que se apanha a cada hora, no sítio por onde se passa a
 * essa hora, e os avisos (os oficiais e os que se tiram da previsão).
 *
 * @phpstan-import-type Cell from OpenMeteo
 * @phpstan-import-type Spot from Passage
 *
 * @phpstan-type Hour array{at_m: float, time: string, temp: int, feels: int, code: int, rain_mm: float, rain_chance: int|null, wind: int, gust: int, wind_from: int}
 * @phpstan-type Alert array{kind: string, level: string, title: string, advice: string, text: string|null, source: string, area: string|null, when: string}
 */
class DayForecast
{
    /** Hora de saída quando a pessoa não diz outra. */
    public const HOUR = 8;

    /** Os avisos contam entre estas horas, mesmo que se acabe mais cedo. */
    private const WINDOW = [6, 21];

    private const PORTUGAL = 'Europe/Lisbon';

    private const SPAIN = 'Europe/Madrid';

    /** O ar arrefece com a altitude (°C por metro): a quadrícula é mais alta ou mais baixa do que o trilho. */
    private const LAPSE = 0.0065;

    /** Fora de Portugal e Espanha, ou para lá dos 3 dias dos avisos oficiais: [amarelo, laranja]. */
    private const GUST_KMH = [60, 80];

    private const RAIN_MM = [10, 20];

    private const FEELS_HOT = [33, 38];

    private const FEELS_COLD = -6;

    public function __construct(private readonly OpenMeteo $source, private readonly WarningsOnTrack $warnings) {}

    /**
     * @param  Track  $track  com `withGeoJson()`
     * @return array<string, mixed>
     */
    public function for(Track $track, TravelMode $mode, string $date, int $hour = self::HOUR, bool $canReverse = false): array
    {
        return $this->days([['track' => $track, 'date' => $date]], $mode, $hour, $canReverse)[0];
    }

    /**
     * Vários dias de uma vez, para se pedir tudo junto.
     *
     * @param  list<array{track: Track, date: string}>  $days
     * @return list<array<string, mixed>>
     */
    public function days(array $days, TravelMode $mode, int $hour = self::HOUR, bool $canReverse = false): array
    {
        $passages = array_map(fn (array $day) => self::inReach($day['date']) ? Passage::of($day['track'], $mode) : null, $days);
        $cells = [];
        foreach ($passages as $passage) {
            array_push($cells, ...($passage?->cells() ?? []));
        }
        $forecast = $cells === [] ? [] : $this->source->forecast(array_values(array_unique($cells)));

        $result = [];
        foreach ($days as $i => $day) {
            $result[] = $this->day($day['track'], $day['date'], $passages[$i], $forecast, $mode, $hour, $canReverse);
        }

        return $result;
    }

    /** O último dia com previsão. */
    public static function lastDate(): string
    {
        return self::today()->addDays(OpenMeteo::DAYS - 1)->toDateString();
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Europe/Lisbon')->startOfDay();
    }

    private static function inReach(string $date): bool
    {
        return $date >= self::today()->toDateString() && $date <= self::lastDate();
    }

    /**
     * @param  array<string, Cell>  $forecast
     * @return array<string, mixed>
     */
    private function day(Track $track, string $date, ?Passage $passage, array $forecast, TravelMode $mode, int $hour, bool $canReverse): array
    {
        $empty = ['date' => $date, 'summary' => null, 'hours' => [], 'wind' => null, 'alerts' => []];

        if (! self::inReach($date)) {
            return $date > self::lastDate()
                ? [...$empty, 'status' => 'later', 'available_from' => CarbonImmutable::parse($date)->subDays(OpenMeteo::DAYS - 1)->toDateString()]
                : [...$empty, 'status' => 'past'];
        }

        $first = $passage === null ? null : ($forecast[$passage->spots[0]['cell']] ?? null);
        $timezone = $first === null ? self::PORTUGAL : self::timezone($first['timezone'], $passage->spots[0]);
        $midnight = CarbonImmutable::parse($date, $timezone);
        $official = $this->warnings->between(
            $track->id,
            $midnight->setTime(self::WINDOW[0], 0),
            $midnight->setTime(self::WINDOW[1], 0),
        );

        if ($passage === null || $first === null) {
            return [...$empty, 'status' => 'unavailable', 'alerts' => $official];
        }

        $start = $midnight->setTime($hour, 0);
        $hours = [];
        foreach ($passage->spots as $spot) {
            $reading = $this->reading($spot, $forecast[$spot['cell']] ?? null, $start->addSeconds((int) ($spot['minutes'] * 60)));
            if ($reading !== null) {
                $hours[] = $reading;
            }
        }

        if ($hours === []) {
            return [...$empty, 'status' => 'unavailable', 'alerts' => $official];
        }

        $sun = $first['sun'][$date] ?? null;
        $kinds = array_column($official, 'kind');
        $own = array_filter($this->own($hours), fn (array $alert) => ! in_array($alert['kind'], $kinds, true));

        return [
            'date' => $date,
            'status' => 'ok',
            'summary' => [
                'hour' => $hour,
                'code' => self::worst(array_column($hours, 'code')),
                'temp_min' => min(array_column($hours, 'temp')),
                'temp_max' => max(array_column($hours, 'temp')),
                'rain_mm' => round(array_sum(array_column($hours, 'rain_mm')), 1),
                'rain_chance' => max(array_map(fn (array $h) => $h['rain_chance'] ?? 0, $hours)),
                'wind' => max(array_column($hours, 'wind')),
                'gust' => max(array_column($hours, 'gust')),
                'sunrise' => $sun === null ? null : self::clock($sun[0], $timezone),
                'sunset' => $sun === null ? null : self::clock($sun[1], $timezone),
                'arrives_at' => self::clock($start->getTimestamp() + (int) ($passage->minutes * 60), $timezone),
                // Sem contar as paragens: chegar em cima do pôr do sol já é chegar de noite.
                'after_dark' => $sun !== null && $start->getTimestamp() + $passage->minutes * 60 > $sun[1],
                'complete' => $passage->complete,
            ],
            'hours' => $hours,
            'wind' => $mode === TravelMode::Bike
                ? Wind::along($passage, $forecast, $midnight->getTimestamp(), $hour, $sun, $canReverse)
                : null,
            'alerts' => self::sorted([...$official, ...$own]),
        ];
    }

    /**
     * @param  Spot  $spot
     * @param  Cell|null  $cell
     * @return Hour|null
     */
    private function reading(array $spot, ?array $cell, CarbonImmutable $time): ?array
    {
        if ($cell === null) {
            return null;
        }

        $hourly = $cell['hourly'];
        $offset = ($time->getTimestamp() - $hourly['time'][0]) / 3600;
        $now = (int) round($offset);
        // A chuva e as rajadas de cada hora são as da hora que acaba nela.
        $next = (int) floor($offset) + 1;

        foreach (['temperature_2m', 'apparent_temperature', 'weather_code', 'wind_speed_10m', 'wind_direction_10m'] as $name) {
            if (! isset($hourly[$name][$now])) {
                return null;
            }
        }

        $colder = $spot['elevation'] === null || $cell['elevation'] === null ? 0.0 : ($cell['elevation'] - $spot['elevation']) * self::LAPSE;

        return [
            'at_m' => $spot['at_m'],
            'time' => $time->format('H:i'),
            'temp' => (int) round($hourly['temperature_2m'][$now] + $colder),
            'feels' => (int) round($hourly['apparent_temperature'][$now] + $colder),
            'code' => (int) max($hourly['weather_code'][$now], self::isThunder($hourly['weather_code'][$next] ?? 0) ? $hourly['weather_code'][$next] : 0),
            'rain_mm' => round((float) ($hourly['precipitation'][$next] ?? 0), 1),
            'rain_chance' => isset($hourly['precipitation_probability'][$next]) ? (int) $hourly['precipitation_probability'][$next] : null,
            'wind' => (int) round($hourly['wind_speed_10m'][$now]),
            'gust' => (int) round($hourly['wind_gusts_10m'][$next] ?? $hourly['wind_speed_10m'][$now]),
            'wind_from' => (int) $hourly['wind_direction_10m'][$now],
        ];
    }

    /**
     * Avisos do james, tirados da previsão.
     *
     * @param  non-empty-list<Hour>  $hours
     * @return list<Alert>
     */
    private function own(array $hours): array
    {
        $found = [];
        $check = function (Kind $kind, callable $level) use (&$found, $hours) {
            $hits = [];
            foreach ($hours as $hour) {
                if (($is = $level($hour)) !== null) {
                    $hits[] = [$hour, $is];
                }
            }
            if ($hits === []) {
                return;
            }

            [$from, $to] = [$hits[0][0], $hits[count($hits) - 1][0]];
            $found[] = [
                'kind' => $kind->value,
                'level' => in_array('orange', array_column($hits, 1), true) ? 'orange' : 'yellow',
                'title' => $kind->label(),
                'advice' => $kind->advice(),
                'text' => sprintf('Ao km %s do trilho.', number_format($from['at_m'] / 1000, 0, ',', ' ')),
                'source' => 'james',
                'area' => null,
                'when' => $from['time'] === $to['time'] ? "pelas {$from['time']}" : "das {$from['time']} às {$to['time']}",
            ];
        };
        $above = fn (string $key, array $limits) => fn (array $hour) => match (true) {
            $hour[$key] >= $limits[1] => 'orange',
            $hour[$key] >= $limits[0] => 'yellow',
            default => null,
        };

        $check(Kind::Thunder, fn (array $h) => self::isThunder($h['code']) ? ($h['code'] === 95 ? 'yellow' : 'orange') : null);
        $check(Kind::Rain, $above('rain_mm', self::RAIN_MM));
        $check(Kind::Wind, $above('gust', self::GUST_KMH));
        $check(Kind::Snow, fn (array $h) => in_array($h['code'], [71, 73, 75, 77, 85, 86], true) ? 'yellow' : null);
        $check(Kind::Heat, $above('feels', self::FEELS_HOT));
        $check(Kind::Cold, fn (array $h) => $h['feels'] <= self::FEELS_COLD ? 'yellow' : null);

        return $found;
    }

    /**
     * O pior primeiro.
     *
     * @param  list<Alert>  $alerts
     * @return list<Alert>
     */
    private static function sorted(array $alerts): array
    {
        usort($alerts, fn (array $a, array $b) => array_search($b['level'], OfficialWarnings::LEVELS, true) <=> array_search($a['level'], OfficialWarnings::LEVELS, true));

        return $alerts;
    }

    /**
     * O tempo que marca o dia: chuva, neve ou trovoada se houver; sem isso, o mais comum.
     *
     * @param  non-empty-list<int>  $codes
     */
    private static function worst(array $codes): int
    {
        if (max($codes) >= 51) {
            return max($codes);
        }

        $counts = array_count_values($codes);
        arsort($counts);

        return (int) array_key_first($counts);
    }

    private static function isThunder(int|float|null $code): bool
    {
        return $code !== null && $code >= 95;
    }

    /**
     * A hora do sítio de onde se parte, que vale para o dia todo. Junto à fronteira a
     * quadrícula pode cair do outro lado: decide o município do ponto de partida.
     *
     * @param  Spot  $spot
     */
    private static function timezone(string $ofCell, array $spot): string
    {
        if (! in_array($ofCell, [self::PORTUGAL, self::SPAIN], true)) {
            return $ofCell;
        }

        // Folga de ~300 m: os limites estão simplificados e deixam de fora margens e praias.
        return DB::table('municipalities')
            ->whereRaw('ST_DWithin(geom, ST_SetSRID(ST_MakePoint(?, ?), 4326), 0.003)', [$spot['lon'], $spot['lat']])
            ->exists() ? self::PORTUGAL : self::SPAIN;
    }

    private static function clock(int $timestamp, string $timezone): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, $timezone)->format('H:i');
    }
}
