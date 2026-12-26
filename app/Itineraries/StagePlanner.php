<?php

namespace App\Itineraries;

use App\Enums\TravelMode;
use App\Models\Track;
use App\Tracks\TrackProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sugere onde acabar cada dia num trilho grande: dias com o mesmo esforço
 * (distância e subida) e, se houver onde dormir ali perto, a acabar lá.
 *
 * @phpstan-type Lodging array{id: int, name: string, category: string, lat: float, lon: float, distance_m: float, offset_m: float}
 * @phpstan-type Cut array{distance_m: float, name: string}
 */
class StagePlanner
{
    /** Trilhos mais curtos do que isto não se dividem. */
    public const MIN_TRACK_M = 2000.0;

    /** Uma etapa não pode ser mais curta do que isto. */
    public const MIN_STAGE_M = 500.0;

    public const MAX_DAYS = 60;

    /** Nome de um fim de etapa: dois cabem no nome da etapa ("A → B"). */
    public const MAX_NAME = 120;

    /** Pontos que chegam para desenhar o mapa e o perfil. */
    public const MAX_SAMPLES = 6000;

    /** Até onde (m) nos desviamos do trilho para dormir. */
    public const LODGING_CORRIDOR_M = 1000;

    /** Parte do esforço de um dia que se pode ganhar ou perder para acabar perto de onde dormir. */
    private const SNAP = 0.15;

    public function suggestedDays(TrackProfile $profile, TravelMode $mode): int
    {
        $minutes = $mode->minutes($profile->distanceM(), $profile->gainM());

        return $this->clampDays($profile, (int) ceil($minutes / $mode->dailyMinutes()));
    }

    /** Pelo menos dois dias, e nenhum mais curto do que o mínimo. */
    public function clampDays(TrackProfile $profile, int $days): int
    {
        return max(2, min($days, $this->maxDays($profile)));
    }

    public function maxDays(TrackProfile $profile): int
    {
        // Folga para as etapas curtas mas íngremes, que ficam com menos distância.
        return max(2, min(self::MAX_DAYS, (int) floor($profile->distanceM() / (2 * self::MIN_STAGE_M))));
    }

    /**
     * Fins de etapa (um a menos do que os dias), por ordem.
     *
     * @param  list<Lodging>  $lodgings
     * @return list<Cut>
     */
    public function cuts(TrackProfile $profile, TravelMode $mode, int $days, array $lodgings = []): array
    {
        $effort = $mode->minutes(...);
        $total = $profile->distanceM();
        $daily = $effort($total, $profile->gainM()) / $days;
        $cuts = [];
        $previous = 0.0;

        for ($day = 1; $day < $days; $day++) {
            $ideal = $profile->distanceAtEffort($effort, $daily * $day);
            $earliest = $previous + self::MIN_STAGE_M;
            $latest = $total - self::MIN_STAGE_M * ($days - $day);
            $best = null;
            $bestGap = $daily * self::SNAP;

            foreach ($lodgings as $lodging) {
                $at = $lodging['distance_m'];
                if ($at < $earliest || $at > $latest) {
                    continue;
                }

                $gap = abs($effort($at, $profile->gainAt($at)) - $daily * $day);
                if ($gap < $bestGap) {
                    $best = $lodging;
                    $bestGap = $gap;
                }
            }

            $distance = round($best['distance_m'] ?? max($earliest, min($latest, $ideal)), 1);
            $cuts[] = ['distance_m' => $distance, 'name' => $best['name'] ?? self::markName($distance)];
            $previous = $distance;
        }

        return $cuts;
    }

    public static function markName(float $distanceM): string
    {
        return 'km '.number_format($distanceM / 1000, 1, ',', '');
    }

    /**
     * Sítios para dormir perto de uma rota, com a distância desde o início dela.
     *
     * @return list<Lodging>
     */
    public function routeLodgings(RouteLine $line): array
    {
        $found = [];

        foreach ($line->pieces as $piece) {
            foreach ($this->lodgings($piece['track'], $piece['profile']) as $lodging) {
                $lodging['distance_m'] = round($lodging['distance_m'] + $piece['start'], 1);
                // No fim de uma etapa, o mesmo sítio está perto das duas: fica a mais próxima.
                if (! isset($found[$lodging['id']]) || $lodging['offset_m'] < $found[$lodging['id']]['offset_m']) {
                    $found[$lodging['id']] = $lodging;
                }
            }
        }

        usort($found, fn (array $a, array $b) => $a['distance_m'] <=> $b['distance_m']);

        return $found;
    }

    /**
     * Sítios para dormir (aprovados) perto do trilho, pela ordem em que aparecem.
     *
     * @return list<Lodging>
     */
    public function lodgings(Track $track, TrackProfile $profile): array
    {
        // Pedaços curtos com caixa, como em ItineraryPresenter::poiGroups():
        // comparar cada POI com a linha inteira é muito lento.
        $rows = DB::select(
            <<<'SQL'
                WITH pieces AS MATERIALIZED (
                    SELECT ST_Subdivide(ST_Force2D(geom), 64) AS geom FROM tracks WHERE id = ?
                ), areas AS MATERIALIZED (
                    SELECT geom::geography AS geog, ST_Expand(
                        geom,
                        ? / (110000 * cos(radians(LEAST(89, GREATEST(abs(ST_YMin(geom)), abs(ST_YMax(geom))) + 0.1)))),
                        ? / 110000.0
                    ) AS box
                    FROM pieces
                ), near AS MATERIALIZED (
                    SELECT p.id, MIN(ST_Distance(p.location::geography, a.geog)) AS offset_m
                    FROM areas a
                    JOIN pois p ON p.status = 'approved'
                        AND p.location && a.box
                        AND ST_DWithin(p.location::geography, a.geog, ?)
                    JOIN poi_categories pc ON pc.id = p.poi_category_id AND pc."group" = 'dormir'
                    GROUP BY p.id
                )
                SELECT p.id, p.name, pc.name AS category, ST_Y(p.location) AS lat, ST_X(p.location) AS lon,
                    n.offset_m, ST_LineLocatePoint(ST_Force2D(t.geom), p.location) AS fraction
                FROM near n
                JOIN pois p ON p.id = n.id
                JOIN poi_categories pc ON pc.id = p.poi_category_id
                JOIN tracks t ON t.id = ?
                ORDER BY fraction, p.id
                SQL,
            [$track->id, self::LODGING_CORRIDOR_M, self::LODGING_CORRIDOR_M, self::LODGING_CORRIDOR_M, $track->id],
        );

        return array_map(fn (array $row) => [
            'id' => (int) $row['id'],
            'name' => Str::limit((string) $row['name'], self::MAX_NAME, ''),
            'category' => (string) $row['category'],
            'lat' => (float) $row['lat'],
            'lon' => (float) $row['lon'],
            'distance_m' => round($profile->distanceAtFraction((float) $row['fraction']), 1),
            'offset_m' => round((float) $row['offset_m']),
        ], array_map(fn (object $row) => (array) $row, array_values($rows)));
    }
}
