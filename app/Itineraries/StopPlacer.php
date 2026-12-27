<?php

namespace App\Itineraries;

use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use Illuminate\Support\Facades\DB;

/**
 * Põe cada paragem no dia certo depois de as etapas mudarem: dorme-se onde o
 * dia acaba, come-se e visita-se onde o dia passa. Um sítio para dormir longe
 * de todos os fins de dia fica no dia que passa por ele.
 */
class StopPlacer
{
    /** Uma paragem fica no dia em que está se outro não for mais perto do que isto (m). */
    private const KEEP_M = 500;

    /** Até onde um sítio para dormir conta como "no fim do dia" (m). */
    private const NIGHT_M = 2000;

    /** Uma paragem sem dia só entra num dia que passe a menos do que isto (m). */
    private const REACH_M = 5000;

    /** Com `$only`, só essa paragem: as outras ficam onde estão. */
    public function place(Itinerary $itinerary, ?ItineraryStop $only = null): void
    {
        // Em 3857 as distâncias vêm esticadas por 1/cos(latitude).
        $rows = DB::select(<<<'SQL'
            WITH stages AS MATERIALIZED (
                SELECT it.id, it.day, ST_Transform(ST_Force2D(t.geom), 3857) AS line
                FROM itinerary_tracks it JOIN tracks t ON t.id = it.track_id
                WHERE it.itinerary_id = ? AND it.kind = 'stage'
            )
            SELECT s.id AS stop_id, s.kind, s.itinerary_track_id AS current_id, g.id AS leg_id,
                cos(radians(ST_Y(s.location))) * ST_Distance(g.line, ST_Transform(s.location, 3857)) AS from_line,
                cos(radians(ST_Y(s.location))) * ST_Distance(ST_EndPoint(g.line), ST_Transform(s.location, 3857)) AS from_end
            FROM itinerary_stops s CROSS JOIN stages g
            WHERE s.itinerary_id = ? AND s.location IS NOT NULL AND (?::bigint IS NULL OR s.id = ?)
            ORDER BY s.id, g.day
            SQL, [$itinerary->id, $itinerary->id, $only?->id, $only?->id]);

        foreach (collect($rows)->groupBy('stop_id') as $stopId => $options) {
            $atNight = $options->first()->kind === StopKind::Sleep->value && $options->min('from_end') <= self::NIGHT_M;
            $away = $atNight ? 'from_end' : 'from_line';
            $best = $options->sortBy($away)->first();
            $current = $options->firstWhere('leg_id', $best->current_id);
            $keep = $current !== null
                ? $current->{$away} <= $best->{$away} + self::KEEP_M
                : $best->{$away} > self::REACH_M;

            if (! $keep) {
                $itinerary->stops()->whereKey($stopId)->update(['itinerary_track_id' => $best->leg_id]);
            }
        }
    }
}
