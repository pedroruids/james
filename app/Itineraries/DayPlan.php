<?php

namespace App\Itineraries;

use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\User;
use App\Tracks\TrackParseException;
use Illuminate\Support\Facades\DB;

/**
 * O plano dos dias de uma rota: as paragens escolhidas e o que há perto de
 * cada etapa para escolher.
 */
class DayPlan
{
    /** Até onde (m) do trilho se sugerem sítios. */
    public const CORRIDOR_M = 1000;

    /** Numa cidade há centenas de cafés: ficam os mais perto do trilho. */
    private const MAX_PER_GROUP = 150;

    public function __construct(
        private readonly StageAdjuster $adjuster,
    ) {}

    /**
     * Paragens da rota, pela ordem em que aparecem no caminho.
     *
     * @return list<array<string, mixed>>
     */
    public function stops(Itinerary $itinerary): array
    {
        // Em 3857 a fração ao longo da linha é proporcional à distância no terreno.
        $stops = ItineraryStop::query()
            ->where('itinerary_stops.itinerary_id', $itinerary->id)
            ->withCoordinates()
            ->leftJoin('itinerary_tracks AS it', 'it.id', '=', 'itinerary_stops.itinerary_track_id')
            ->leftJoin('tracks AS t', 't.id', '=', 'it.track_id')
            ->selectRaw(<<<'SQL'
                ST_LineLocatePoint(
                    ST_Transform(ST_Force2D(t.geom), 3857), ST_Transform(itinerary_stops.location, 3857)
                ) * t.distance_m AS at_m,
                ST_Distance(ST_Force2D(t.geom)::geography, itinerary_stops.location::geography) AS away_m,
                t.distance_m AS leg_m
                SQL)
            ->with('poi.category')
            ->orderByRaw('it.position NULLS LAST, at_m NULLS LAST, itinerary_stops.id')
            ->get();

        return array_values($stops->map(fn (ItineraryStop $stop) => [
            'id' => $stop->id,
            'leg_id' => $stop->itinerary_track_id,
            'kind' => $stop->kind->value,
            'name' => $stop->name,
            'note' => $stop->note,
            'booking' => $stop->booking,
            'remind_on' => $stop->remind_on?->toDateString(),
            'lat' => self::number($stop, 'lat'),
            'lon' => self::number($stop, 'lon'),
            'at_m' => self::number($stop, 'at_m'),
            'away_m' => self::number($stop, 'away_m'),
            // Quanto falta para o fim do dia: diz se convém acabar a etapa ali.
            'to_end_m' => self::number($stop, 'at_m') === null
                ? null
                : max(0.0, (float) $stop->getAttribute('leg_m') - (float) $stop->getAttribute('at_m')),
            'poi' => $stop->poi ? [
                'id' => $stop->poi->id,
                'category' => $stop->poi->category->name,
                'phone' => $stop->poi->phone,
                'website' => $stop->poi->website,
            ] : null,
        ])->all());
    }

    /**
     * Sítios perto da etapa, por ordem: POIs aprovados (e os que o próprio
     * propôs) e o que ver, se a rota vier de um Caminho.
     *
     * @return list<array<string, mixed>>
     */
    public function nearby(Itinerary $itinerary, ItineraryTrack $leg, ?User $viewer): array
    {
        // Linha em pedaços curtos, como em ItineraryPresenter::poiGroups().
        $rows = DB::select(<<<'SQL'
            WITH line AS MATERIALIZED (
                SELECT ST_Force2D(geom) AS geom, ST_Transform(ST_Force2D(geom), 3857) AS flat, distance_m
                FROM tracks WHERE id = ?
            ), pieces AS MATERIALIZED (
                SELECT ST_Subdivide(geom, 64) AS geom FROM line
            ), places AS (
                SELECT p.id AS poi_id, NULL::bigint AS point_id, p.name, c."group" AS grp, c.name AS category,
                    p.stamps, p.phone, p.website, p.location, p.status = 'pending' AS pending
                FROM pois p JOIN poi_categories c ON c.id = p.poi_category_id
                WHERE p.status = 'approved' OR (p.status = 'pending' AND p.user_id = ?)
                UNION ALL
                SELECT NULL, cp.id, cp.title, 'ver', COALESCE(cp.category, 'A não perder'),
                    false, NULL, NULL, cp.location, false
                FROM caminho_points cp
                JOIN itineraries plan ON plan.id = ? AND plan.caminho_id = cp.caminho_id
                WHERE cp.kind = 'highlight' AND (cp.mode IS NULL OR cp.mode = plan.mode)
            ), near AS MATERIALIZED (
                SELECT p.poi_id, p.point_id, MIN(ST_Distance(p.location::geography, a.geom::geography)) AS away
                FROM pieces a
                JOIN places p ON p.location && ST_Expand(a.geom, ? / 70000.0)
                    AND ST_DWithin(p.location::geography, a.geom::geography, ?)
                GROUP BY p.poi_id, p.point_id
            ), ranked AS (
                SELECT p.*, n.away, ROW_NUMBER() OVER (PARTITION BY p.grp ORDER BY n.point_id NULLS LAST, n.away) AS rank
                FROM near n
                JOIN places p ON p.poi_id = n.poi_id OR p.point_id = n.point_id
            )
            SELECT r.poi_id, r.point_id, r.name, r.grp, r.category, r.stamps, r.phone, r.website, r.pending, r.away,
                ST_Y(r.location) AS lat, ST_X(r.location) AS lon,
                ST_LineLocatePoint(line.flat, ST_Transform(r.location, 3857)) * line.distance_m AS at_m
            FROM ranked r CROSS JOIN line
            WHERE r.rank <= ?
            ORDER BY at_m, r.name
            SQL, [
            $leg->track_id, $viewer?->id, $itinerary->source_itinerary_id,
            self::CORRIDOR_M, self::CORRIDOR_M, self::MAX_PER_GROUP,
        ]);

        return array_map(fn (array $row) => [
            'key' => $row['poi_id'] !== null ? 'p'.$row['poi_id'] : 'c'.$row['point_id'],
            'poi_id' => $row['poi_id'] === null ? null : (int) $row['poi_id'],
            'name' => (string) $row['name'],
            'group' => (string) $row['grp'],
            'category' => (string) $row['category'],
            'stamps' => (bool) $row['stamps'],
            'phone' => $row['phone'],
            'website' => $row['website'],
            'pending' => (bool) $row['pending'],
            'lat' => (float) $row['lat'],
            'lon' => (float) $row['lon'],
            'at_m' => round((float) $row['at_m']),
            'away_m' => round((float) $row['away']),
        ], array_map(fn (object $row) => (array) $row, array_values($rows)));
    }

    /**
     * Noites escolhidas ao ajustar as etapas ("durmo aqui"): entram no plano,
     * por reservar. Uma dormida já reservada não se troca.
     *
     * @param  array<int, int|null>  $poiIds  fim do dia (a partir de 0) => POI
     */
    public function sleepAtEnds(Itinerary $itinerary, array $poiIds, User $user): void
    {
        $stages = $itinerary->stages()->get()->values();

        foreach ($poiIds as $index => $poiId) {
            $leg = $stages[$index] ?? null;
            $poi = $poiId === null ? null : Poi::query()->visibleTo($user)->withCoordinates()->find($poiId);

            if ($leg === null || $poi === null) {
                continue;
            }

            $stop = $itinerary->stops()
                ->where('kind', StopKind::Sleep)
                ->where('itinerary_track_id', $leg->id)
                ->first();

            if ($stop?->booking === ItineraryStop::BOOKING_DONE || $stop?->poi_id === $poi->id) {
                continue;
            }

            $stop ??= new ItineraryStop(['kind' => StopKind::Sleep, 'booking' => ItineraryStop::BOOKING_TODO]);
            $stop->fill(['itinerary_track_id' => $leg->id, 'poi_id' => $poi->id, 'name' => $poi->name]);
            $stop->setLocation((float) $poi->getAttribute('lat'), (float) $poi->getAttribute('lon'));
            $itinerary->stops()->save($stop);
        }
    }

    /**
     * Muda o fim do dia para onde se vai dormir.
     *
     * @throws TrackParseException
     */
    public function endDayAt(User $user, Itinerary $itinerary, ItineraryStop $stop): void
    {
        $line = $this->adjuster->line($itinerary);
        $current = $this->adjuster->current($line);
        $day = array_search($stop->itinerary_track_id, array_map(fn (array $p) => $p['leg']->id, $line->pieces), true);

        if ($day === false || ! isset($current['cuts'][$day])) {
            throw new TrackParseException('Este é o último dia: a rota acaba onde está.');
        }

        // O sítio pode ficar antes do fim deste dia ou já no seguinte.
        $best = null;
        foreach ([$day, $day + 1] as $i) {
            $piece = $line->pieces[$i];
            $row = DB::selectOne(<<<'SQL'
                SELECT ST_LineLocatePoint(ST_Force2D(t.geom), s.location) AS f,
                    ST_Distance(ST_Force2D(t.geom)::geography, s.location::geography) AS away
                FROM tracks t, itinerary_stops s WHERE t.id = ? AND s.id = ?
                SQL, [$piece['track']->id, $stop->id]);

            if ($row?->f !== null && ($best === null || $row->away < $best['away'])) {
                $best = [
                    'away' => (float) $row->away,
                    'distance_m' => round($piece['start'] + $piece['profile']->distanceAtFraction((float) $row->f), 1),
                ];
            }
        }

        if ($best === null || $best['away'] > StagePlanner::LODGING_CORRIDOR_M) {
            throw new TrackParseException('Este sítio fica longe do trilho: o dia não pode acabar lá.');
        }

        $cuts = array_map(fn (array $c) => ['distance_m' => $c['distance_m'], 'name' => $c['name']], $current['cuts']);
        $cuts[$day] = ['distance_m' => $best['distance_m'], 'name' => mb_substr($stop->name, 0, StagePlanner::MAX_NAME)];

        $this->adjuster->adjust($user, $itinerary, $line->version(), $cuts, $current['start'], $current['end']);
    }

    private static function number(ItineraryStop $stop, string $attribute): ?float
    {
        $value = $stop->getAttribute($attribute);

        return $value === null ? null : (float) $value;
    }
}
