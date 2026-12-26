<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use Illuminate\Support\Facades\DB;

/**
 * Põe cada paragem no dia certo depois de as etapas mudarem: dorme-se onde o
 * dia acaba, come-se e visita-se onde o dia passa.
 */
class StopPlacer
{
    /** Uma paragem fica no dia em que está se outro não for mais perto do que isto (m). */
    private const KEEP_M = 500;

    /** Uma paragem sem dia só entra num dia que passe a menos do que isto (m). */
    private const REACH_M = 5000;

    public function place(Itinerary $itinerary): void
    {
        // Em 3857 as distâncias vêm esticadas por 1/cos(latitude).
        $rows = DB::select(<<<'SQL'
            WITH stages AS MATERIALIZED (
                SELECT it.id, it.day, ST_Transform(ST_Force2D(t.geom), 3857) AS line
                FROM itinerary_tracks it JOIN tracks t ON t.id = it.track_id
                WHERE it.itinerary_id = ? AND it.kind = 'stage'
            )
            SELECT s.id AS stop_id, s.itinerary_track_id AS current_id, g.id AS leg_id,
                cos(radians(ST_Y(s.location))) * ST_Distance(
                    CASE WHEN s.kind = 'sleep' THEN ST_EndPoint(g.line) ELSE g.line END,
                    ST_Transform(s.location, 3857)
                ) AS away
            FROM itinerary_stops s CROSS JOIN stages g
            WHERE s.itinerary_id = ? AND s.location IS NOT NULL
            ORDER BY s.id, away, g.day
            SQL, [$itinerary->id, $itinerary->id]);

        foreach (collect($rows)->groupBy('stop_id') as $stopId => $options) {
            $best = $options->first();
            $current = $options->firstWhere('leg_id', $best->current_id);
            $keep = $current !== null
                ? $current->away <= $best->away + self::KEEP_M
                : $best->away > self::REACH_M;

            if (! $keep) {
                $itinerary->stops()->whereKey($stopId)->update(['itinerary_track_id' => $best->leg_id]);
            }
        }
    }
}
