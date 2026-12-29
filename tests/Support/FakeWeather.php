<?php

namespace Tests\Support;

use App\Weather\OpenMeteo;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Respostas do Open-Meteo no formato verdadeiro: 16 dias de hora a hora, a partir de hoje.
 */
class FakeWeather
{
    /** Bom tempo, com vento norte fraco. */
    private const FINE = [
        'temperature_2m' => 18, 'apparent_temperature' => 17, 'precipitation' => 0, 'precipitation_probability' => 5,
        'weather_code' => 1, 'wind_speed_10m' => 6, 'wind_direction_10m' => 0, 'wind_gusts_10m' => 12,
    ];

    /**
     * @param  array<string, array<string, int|float>>  $at  "2026-12-30 15:00" (UTC) => valores que mudam nessa hora
     * @param  array<string, int|float>  $always  valores que mudam em todas as horas
     * @param  array<string, string>  $timezones  longitude pedida ("-7.45") => fuso da quadrícula
     */
    public static function forecast(array $at = [], array $always = [], array $timezones = []): void
    {
        Http::fake(['api.open-meteo.com/*' => function (Request $request) use ($at, $always, $timezones) {
            $count = count(explode(',', (string) $request['latitude']));
            $body = self::location($at, $always);
            $cells = array_map(fn (string $lon) => [...$body, 'timezone' => $timezones[$lon] ?? 'Europe/Lisbon'], explode(',', (string) $request['longitude']));

            return Http::response($count === 1 ? $cells[0] : $cells);
        }]);
    }

    /**
     * @param  array<string, array<string, int|float>>  $at
     * @param  array<string, int|float>  $always
     * @return array<string, mixed>
     */
    private static function location(array $at, array $always): array
    {
        $midnight = CarbonImmutable::now('UTC')->startOfDay();
        $hourly = ['time' => []];
        $daily = ['time' => [], 'sunrise' => [], 'sunset' => []];

        for ($hour = 0; $hour < OpenMeteo::DAYS * 24; $hour++) {
            $time = $midnight->addHours($hour);
            $hourly['time'][] = $time->getTimestamp();
            foreach ([...self::FINE, ...$always, ...($at[$time->format('Y-m-d H:i')] ?? [])] as $name => $value) {
                $hourly[$name][] = $value;
            }
        }
        for ($day = 0; $day < OpenMeteo::DAYS; $day++) {
            $date = $midnight->addDays($day);
            $daily['time'][] = $date->getTimestamp();
            $daily['sunrise'][] = $date->setTime(7, 58)->getTimestamp();
            $daily['sunset'][] = $date->setTime(17, 15)->getTimestamp();
        }

        return [
            'latitude' => 41.15, 'longitude' => -8.6, 'utc_offset_seconds' => 0, 'timezone' => 'Europe/Lisbon',
            'elevation' => 100.0, 'hourly' => $hourly, 'daily' => $daily,
        ];
    }
}
