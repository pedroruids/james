<?php

namespace App\Itineraries;

use App\Enums\CaminhoKind;
use App\Enums\TravelMode;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use Illuminate\Support\Facades\DB;

/**
 * Prepara um Caminho (planos por modo, pontos e serviços por quilómetro)
 * para as páginas.
 */
class CaminhoPresenter
{
    /** Um ponto mais longe do traçado do que isto (m) não aparece nesse plano. */
    private const POINT_MAX_M = 1500;

    /**
     * @return array<string, mixed>
     */
    public function summary(Caminho $caminho): array
    {
        $plans = $caminho->plans()->withTotals()->get()->keyBy(fn (Itinerary $i) => (string) $i->mode?->value);
        $modes = [];
        // A Compostela é para quem chega a Santiago: sair de lá não conta.
        $reachesSantiago = $caminho->ends_at === 'Santiago de Compostela';

        foreach (TravelMode::cases() as $mode) {
            $plan = $plans->get($mode->value);
            if ($plan) {
                $distance = (float) $plan->getAttribute('distance_m');
                $modes[] = [
                    'mode' => $mode->value,
                    'plan' => $plan->slug,
                    'param' => $mode->param(),
                    'label' => $mode->label(),
                    'stages' => (int) $plan->getAttribute('stages_count'),
                    'distance_m' => $distance,
                    'compostela_km' => $reachesSantiago ? $mode->compostelaKm() : null,
                    'compostela' => $reachesSantiago && $distance >= $mode->compostelaKm() * 1000,
                ];
            }
        }

        return [
            'slug' => $caminho->slug,
            'kind' => $caminho->kind->value,
            'name' => $caminho->name,
            'starts_at' => $caminho->starts_at,
            'ends_at' => $caminho->ends_at,
            'summary' => $caminho->summary,
            'best_season' => $caminho->best_season,
            'modes' => $modes,
        ];
    }

    /**
     * Pontos do Caminho por ordem de passagem no plano, com a etapa e o km.
     *
     * @return list<array<string, mixed>>
     */
    public function points(Caminho $caminho, Itinerary $plan, ?ItineraryTrack $leg = null): array
    {
        // Em 3857 a fração ao longo da linha é proporcional à distância no terreno.
        $rows = DB::select(<<<'SQL'
            SELECT * FROM (
                SELECT DISTINCT ON (p.id)
                    p.id, p.kind, p.title, p.body, p.category, p.source_url, p.confirmed,
                    ST_X(p.location) AS lon, ST_Y(p.location) AS lat,
                    it.id AS leg_id, it.day,
                    ST_LineLocatePoint(
                        ST_Transform(ST_Force2D(t.geom), 3857), ST_Transform(p.location, 3857)
                    ) * t.distance_m AS at_m
                FROM caminho_points p
                JOIN itinerary_tracks it ON it.itinerary_id = ? AND it.kind = 'stage'
                JOIN tracks t ON t.id = it.track_id
                WHERE p.caminho_id = ? AND (p.mode IS NULL OR p.mode = ?)
                    AND ST_DWithin(ST_Force2D(t.geom)::geography, p.location::geography, ?)
                ORDER BY p.id, round(ST_Distance(ST_Force2D(t.geom)::geography, p.location::geography)), it.day
            ) nearest
            ORDER BY day, at_m, id
            SQL, [$plan->id, $caminho->id, $plan->mode?->value, self::POINT_MAX_M]);

        $points = [];
        foreach ($rows as $row) {
            if ($leg !== null && (int) $row->leg_id !== $leg->id) {
                continue;
            }

            $points[] = [
                'id' => (int) $row->id,
                'kind' => (string) $row->kind,
                'title' => (string) $row->title,
                'body' => (string) $row->body,
                'category' => $row->category,
                'source_url' => $row->source_url,
                'confirmed' => (bool) $row->confirmed,
                'lon' => (float) $row->lon,
                'lat' => (float) $row->lat,
                'leg_id' => (int) $row->leg_id,
                'day' => (int) $row->day,
                'at_m' => round((float) $row->at_m),
            ];
        }

        return $points;
    }

    /**
     * Serviços aprovados à volta da etapa, pela ordem em que aparecem. A
     * credencial só interessa nos Caminhos de Santiago.
     *
     * @return list<array<string, mixed>>
     */
    public function services(Caminho $caminho, ItineraryTrack $leg, TravelMode $mode): array
    {
        $meters = (int) config('james.poi_corridor_m');
        $stamps = $caminho->kind === CaminhoKind::Santiago;
        $categories = [
            'albergue', 'alojamento', 'parque-campismo', 'restaurante', 'cafe', 'mercearia',
            'agua', 'farmacia', 'saude', 'multibanco',
            ...($stamps ? ['carimbo'] : []),
            ...($mode === TravelMode::Bike ? ['oficina-bicicletas'] : []),
        ];
        $marks = implode(',', array_fill(0, count($categories), '?'));

        // Linha em pedaços curtos, como em ItineraryPresenter::poiGroups().
        $rows = DB::select(<<<SQL
            WITH line AS MATERIALIZED (
                SELECT ST_Force2D(geom) AS geom, ST_Transform(ST_Force2D(geom), 3857) AS flat, distance_m
                FROM tracks WHERE id = ?
            ), pieces AS MATERIALIZED (
                SELECT ST_Subdivide(geom, 64) AS geom FROM line
            ), near AS (
                SELECT p.id, MIN(ST_Distance(p.location::geography, a.geom::geography)) AS away
                FROM pieces a
                JOIN pois p ON p.status = 'approved'
                    AND p.location && ST_Expand(a.geom, ? / 70000.0)
                    AND ST_DWithin(p.location::geography, a.geom::geography, ?)
                GROUP BY p.id
            )
            SELECT p.id, p.name, c.slug, c.name AS category, p.stamps, near.away,
                ST_LineLocatePoint(line.flat, ST_Transform(p.location, 3857)) * line.distance_m AS at_m
            FROM near
            JOIN pois p ON p.id = near.id
            JOIN poi_categories c ON c.id = p.poi_category_id
            CROSS JOIN line
            WHERE c.slug IN ({$marks}) OR (p.stamps AND ?)
            ORDER BY at_m, p.id
            SQL, [$leg->track_id, $meters, $meters, ...$categories, $stamps]);

        $services = [];
        foreach ($rows as $row) {
            $services[] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'category_slug' => (string) $row->slug,
                'category' => (string) $row->category,
                'stamps' => $stamps && $row->stamps,
                'away_m' => round((float) $row->away),
                'at_m' => round((float) $row->at_m),
            ];
        }

        return $services;
    }
}
