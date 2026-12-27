<?php

namespace App\Courses;

use App\Enums\ActivityType;

/**
 * Um percurso para seguir num aparelho: a linha e os sítios, cada um preso ao
 * ponto da linha onde se passa por ele.
 */
final class Course
{
    /** Um sítio mais longe (m) do que isto não é um aviso no caminho. */
    public const MAX_AWAY_M = 1000.0;

    private const EARTH_RADIUS_M = 6371008.8;

    /**
     * @param  list<list<float>>  $coordinates  [lon, lat, altitude?]
     * @param  list<CoursePlace>  $places
     */
    public function __construct(
        public readonly string $name,
        public readonly ActivityType $activity,
        public readonly array $coordinates,
        public readonly array $places = [],
    ) {}

    /**
     * A linha com a distância acumulada, com um ponto a mais em frente a cada
     * sítio: num trilho desenhado os pontos podem estar a centenas de metros.
     *
     * @return list<array{lon: float, lat: float, ele: float|null, distance_m: float, places: list<CoursePlace>}>
     */
    public function points(): array
    {
        /** @var array<int, list<array{t: float, place: CoursePlace}>> $onSegment */
        $onSegment = [];
        foreach ($this->places as $place) {
            $spot = $this->locate($place);
            if ($spot !== null && $spot['away_m'] <= self::MAX_AWAY_M) {
                $onSegment[$spot['segment']][] = ['t' => $spot['t'], 'place' => $place];
            }
        }

        // Primeiro a linha com os pontos a mais; depois as distâncias.
        /** @var list<array{list<float>, list<CoursePlace>}> $line */
        $line = [];
        foreach ($this->coordinates as $i => $c) {
            $line[] = [$c, []];

            $spots = $onSegment[$i] ?? [];
            usort($spots, fn (array $a, array $b) => $a['t'] <=> $b['t']);
            foreach ($spots as ['t' => $t, 'place' => $place]) {
                $next = $this->coordinates[$i + 1];
                $spot = [$c[0] + ($next[0] - $c[0]) * $t, $c[1] + ($next[1] - $c[1]) * $t];
                if (isset($c[2], $next[2])) {
                    $spot[] = $c[2] + ($next[2] - $c[2]) * $t;
                }
                $line[] = [$spot, [$place]];
            }
        }

        $points = [];
        $distance = 0.0;
        $last = null;
        foreach ($line as [$c, $places]) {
            $distance += $last === null ? 0.0 : self::distance($last[0], $last[1], $c[0], $c[1]);
            $points[] = ['lon' => $c[0], 'lat' => $c[1], 'ele' => $c[2] ?? null, 'distance_m' => $distance, 'places' => $places];
            $last = $c;
        }

        return $points;
    }

    /** Distância (m) do sítio à linha, ou null se não houver linha. */
    public function awayFrom(CoursePlace $place): ?float
    {
        return $this->locate($place)['away_m'] ?? null;
    }

    /**
     * O ponto da linha mais perto do sítio.
     *
     * @return array{segment: int, t: float, away_m: float}|null
     */
    private function locate(CoursePlace $place): ?array
    {
        $metres = deg2rad(1) * self::EARTH_RADIUS_M;
        $shrink = cos(deg2rad($place->lat));
        $best = null;

        for ($i = 0, $last = count($this->coordinates) - 1; $i < $last; $i++) {
            // Plano local em metros, com o sítio na origem.
            $ax = ($this->coordinates[$i][0] - $place->lon) * $metres * $shrink;
            $ay = ($this->coordinates[$i][1] - $place->lat) * $metres;
            $dx = ($this->coordinates[$i + 1][0] - $place->lon) * $metres * $shrink - $ax;
            $dy = ($this->coordinates[$i + 1][1] - $place->lat) * $metres - $ay;
            $length = $dx * $dx + $dy * $dy;
            $t = $length > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $length)) : 0.0;
            $away = hypot($ax + $dx * $t, $ay + $dy * $t);

            if ($best === null || $away < $best['away_m']) {
                $best = ['segment' => $i, 't' => $t, 'away_m' => $away];
            }
        }

        return $best;
    }

    private static function distance(float $lon1, float $lat1, float $lon2, float $lat2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }
}
