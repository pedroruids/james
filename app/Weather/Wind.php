<?php

namespace App\Weather;

/**
 * O vento visto de cima da bicicleta: contra, a favor ou de lado em cada troço, e se vale
 * a pena sair a outra hora ou fazer o trilho ao contrário.
 *
 * @phpstan-import-type Cell from OpenMeteo
 * @phpstan-import-type Piece from Passage
 */
final class Wind
{
    /** Vento (km/h) abaixo do qual não se sente. */
    private const CALM_KMH = 10;

    /** Quanto tem de baixar o vento contra médio (km/h) para se sugerir outra hora ou outro sentido. */
    private const WORTH_IT_KMH = 4.0;

    private const HOURS = [6, 7, 8, 9, 10, 11, 12, 13, 14];

    /**
     * @param  array<string, Cell>  $cells
     * @param  int  $midnight  início do dia, em segundos unix
     * @param  array{0: int, 1: int}|null  $sun
     * @return array{head_m: float, tail_m: float, side_m: float, calm_m: float, pieces: list<array{from_m: float, to_m: float, side: string, speed: int}>, better_hour: int|null, better_reversed: bool}|null
     */
    public static function along(Passage $passage, array $cells, int $midnight, int $hour, ?array $sun, bool $canReverse): ?array
    {
        $totals = ['head' => 0.0, 'tail' => 0.0, 'side' => 0.0, 'calm' => 0.0];
        $strips = [];

        foreach ($passage->pieces as $piece) {
            $wind = self::at($cells[$piece['cell']] ?? null, $midnight + $hour * 3600 + (int) ($piece['minutes'] * 60));
            if ($wind === null) {
                return null;
            }

            $side = self::side($wind['speed'], $wind['from'], $piece['bearing']);
            $totals[$side] += $piece['to_m'] - $piece['from_m'];
            $last = count($strips) - 1;

            if ($last >= 0 && $strips[$last]['side'] === $side) {
                $strips[$last]['to_m'] = round($piece['to_m']);
                $strips[$last]['speed'] = max($strips[$last]['speed'], (int) round($wind['speed']));
            } else {
                $strips[] = [
                    'from_m' => round($piece['from_m']),
                    'to_m' => round($piece['to_m']),
                    'side' => $side,
                    'speed' => (int) round($wind['speed']),
                ];
            }
        }

        $now = self::headwind($passage, $cells, $midnight + $hour * 3600, false) ?? 0.0;
        $best = [$hour, $now];
        foreach (self::HOURS as $other) {
            $start = $midnight + $other * 3600;
            // Só se propõe andar de dia.
            if ($sun === null || $start < $sun[0] - 1800 || $start + $passage->minutes * 60 > $sun[1]) {
                continue;
            }

            $wind = self::headwind($passage, $cells, $start, false);
            if ($wind !== null && $wind < $best[1]) {
                $best = [$other, $wind];
            }
        }

        $reversed = $canReverse ? self::headwind($passage, $cells, $midnight + $hour * 3600, true) : null;

        return [
            'head_m' => round($totals['head']),
            'tail_m' => round($totals['tail']),
            'side_m' => round($totals['side']),
            'calm_m' => round($totals['calm']),
            'pieces' => $strips,
            'better_hour' => $now - $best[1] >= self::WORTH_IT_KMH ? $best[0] : null,
            'better_reversed' => $reversed !== null && $now - $reversed >= self::WORTH_IT_KMH,
        ];
    }

    /** `$from` é de onde o vento vem, como o dão as previsões. */
    public static function side(float $speed, float $from, float $bearing): string
    {
        $angle = abs(fmod($from - $bearing + 540, 360) - 180);

        return match (true) {
            $speed < self::CALM_KMH => 'calm',
            $angle <= 60 => 'head',
            $angle >= 120 => 'tail',
            default => 'side',
        };
    }

    /**
     * Vento contra médio (km/h); negativo quando é mais a favor.
     *
     * @param  array<string, Cell>  $cells
     */
    private static function headwind(Passage $passage, array $cells, int $start, bool $reversed): ?float
    {
        $sum = 0.0;

        foreach ($passage->pieces as $piece) {
            $minutes = $reversed ? $passage->minutes - $piece['minutes'] : $piece['minutes'];
            $wind = self::at($cells[$piece['cell']] ?? null, $start + (int) ($minutes * 60));
            if ($wind === null) {
                return null;
            }

            $bearing = $piece['bearing'] + ($reversed ? 180 : 0);
            $sum += $wind['speed'] * cos(deg2rad($wind['from'] - $bearing)) * ($piece['to_m'] - $piece['from_m']);
        }

        return $passage->distanceM > 0 ? $sum / $passage->distanceM : null;
    }

    /**
     * @param  Cell|null  $cell
     * @return array{speed: float, from: float}|null
     */
    private static function at(?array $cell, int $time): ?array
    {
        if ($cell === null) {
            return null;
        }

        $hour = (int) round(($time - $cell['hourly']['time'][0]) / 3600);
        $speed = $cell['hourly']['wind_speed_10m'][$hour] ?? null;
        $from = $cell['hourly']['wind_direction_10m'][$hour] ?? null;

        return $speed === null || $from === null ? null : ['speed' => (float) $speed, 'from' => (float) $from];
    }
}
