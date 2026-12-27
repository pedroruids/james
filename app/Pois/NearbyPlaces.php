<?php

namespace App\Pois;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O que há perto de um trilho para escolher onde dormir, comer ou parar.
 */
class NearbyPlaces
{
    /** Até onde (m) do trilho se sugerem sítios. */
    public const CORRIDOR_M = 1000;

    /** Numa cidade há centenas de cafés: ficam os mais perto do trilho. */
    private const MAX_PER_GROUP = 150;

    /**
     * Por ordem de passagem: POIs aprovados (e os que o próprio propôs) e o
     * que ver, se a rota vier do plano de um Caminho.
     *
     * @return list<array<string, mixed>>
     */
    public function along(int $trackId, ?User $viewer, ?int $caminhoPlanId = null): array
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
            $trackId, $viewer?->id, $caminhoPlanId,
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
}
