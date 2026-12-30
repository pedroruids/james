<?php

namespace App\Weather;

/**
 * "Chuva daqui a 40 minutos": junta a chuva de 15 em 15 minutos com o sítio onde se vai
 * estar em cada altura.
 */
class RainAhead
{
    /** Até onde se olha. Mais longe do que isto a hora certa da chuva já é um palpite. */
    public const MINUTES = 120;

    private const STEP = 15;

    /** Chuva (mm em 15 minutos) a partir da qual se avisa: um chuvisco não conta. */
    private const WET_MM = 0.2;

    /** Chuva forte: 10 mm por hora. */
    private const HEAVY_MM = 2.5;

    public function __construct(private readonly OpenMeteo $source) {}

    /**
     * @param  list<array{lat: float, lon: float, in_min: int}>  $points
     * @return array{known: bool, starts_in_min: int|null, ends_in_min: int|null, heavy: bool, thunder: bool}
     */
    public function for(array $points): array
    {
        usort($points, fn (array $a, array $b) => $a['in_min'] <=> $b['in_min']);
        $cells = array_map(fn (array $p) => OpenMeteo::cell($p['lat'], $p['lon']), $points);
        $forecast = $this->source->rain($cells);
        $now = now()->getTimestamp();

        $starts = $ends = null;
        $heavy = $thunder = $known = false;

        for ($minute = 0; $minute <= self::MINUTES; $minute += self::STEP) {
            // O ponto mais próximo desta altura.
            $nearest = 0;
            foreach ($points as $i => $point) {
                if (abs($point['in_min'] - $minute) < abs($points[$nearest]['in_min'] - $minute)) {
                    $nearest = $i;
                }
            }

            $rain = $forecast[$cells[$nearest]] ?? null;
            if ($rain === null) {
                continue;
            }

            // Cada valor é a chuva dos 15 minutos que acabam nessa hora.
            $slot = (int) floor(($now + $minute * 60 - $rain['time'][0]) / (self::STEP * 60)) + 1;
            $mm = $rain['precipitation'][$slot] ?? null;
            if ($mm === null) {
                continue;
            }

            $known = true;
            $storm = ($rain['weather_code'][$slot] ?? 0) >= 95;

            if ($mm >= self::WET_MM || $storm) {
                if ($ends === null) {
                    $starts ??= $minute;
                    $heavy = $heavy || $mm >= self::HEAVY_MM;
                }
                // A trovoada interessa mesmo depois de a primeira chuva parar.
                $thunder = $thunder || $storm;
            } elseif ($starts !== null && $ends === null) {
                $ends = $minute;
            }
        }

        return ['known' => $known, 'starts_in_min' => $starts, 'ends_in_min' => $ends, 'heavy' => $heavy, 'thunder' => $thunder];
    }
}
