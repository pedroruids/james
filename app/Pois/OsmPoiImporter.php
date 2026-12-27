<?php

namespace App\Pois;

use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Osm\OsmFeature;
use App\Terrain\ElevationProvider;
use Illuminate\Support\Facades\DB;

/**
 * Guarda como POIs aprovados os elementos do OpenStreetMap que ficam perto
 * do traçado de uma rota ou de um trilho (albergues, fontes, igrejas, cafés...).
 * Reimportar atualiza os que já existem (pelo `source_ref`), sem duplicar.
 */
class OsmPoiImporter
{
    public function __construct(private readonly ElevationProvider $elevations) {}

    /**
     * @param  list<OsmFeature>  $features
     * @param  bool  $withElevation  ler a altitude de cada sítio demora: não se faz com a pessoa à espera
     * @return array{created: int, updated: int, far: int, ignored: int}
     */
    public function import(array $features, Itinerary|Track $route, float $maxDistanceM = 300.0, bool $withElevation = true): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'far' => 0, 'ignored' => 0];

        /** @var array<string, array{feature: OsmFeature, poi: array{category: string, name: string, address: ?string, website: ?string, phone: ?string, opening_hours: ?string, stamps: bool}}> $candidates */
        $candidates = [];
        foreach ($features as $feature) {
            $mapped = OsmPoiMapper::map($feature);
            if ($mapped === null) {
                $stats['ignored']++;

                continue;
            }
            // O mesmo elemento pode vir em dois pedidos (mosaicos vizinhos).
            $candidates[$feature->ref()] = ['feature' => $feature, 'poi' => $mapped];
        }

        $near = $this->nearRoute(array_values($candidates), $route, $maxDistanceM);
        $stats['far'] = count($candidates) - count($near);

        $categories = PoiCategory::query()->pluck('id', 'slug');
        $elevations = ! $withElevation ? [] : $this->elevations->elevations(array_map(
            fn (array $c) => [$c['feature']->lon, $c['feature']->lat],
            $near,
        ));

        DB::transaction(function () use ($near, $categories, $elevations, &$stats) {
            foreach ($near as $i => ['feature' => $feature, 'poi' => $data]) {
                $categoryId = $categories[$data['category']] ?? null;
                if ($categoryId === null) {
                    $stats['ignored']++;

                    continue;
                }

                $poi = Poi::query()->where('source_ref', $feature->ref())->first();
                if ($poi !== null && ($poi->source !== Poi::SOURCE_OSM || $poi->owner_id !== null)) {
                    continue; // alguém tomou conta da ficha: não mexemos
                }

                $exists = $poi !== null;
                $poi ??= new Poi;
                $poi->fill([
                    'poi_category_id' => $categoryId,
                    'name' => $data['name'],
                    'address' => $data['address'],
                    'website' => $data['website'],
                    'phone' => $data['phone'],
                    'opening_hours' => $data['opening_hours'],
                    'stamps' => $data['stamps'],
                    'elevation_m' => $elevations[$i] ?? $poi->elevation_m,
                ]);
                $poi->forceFill([
                    'source' => Poi::SOURCE_OSM,
                    'source_ref' => $feature->ref(),
                    'status' => Poi::STATUS_APPROVED,
                ]);
                $poi->setLocation($feature->lat, $feature->lon)->save();

                $stats[$exists ? 'updated' : 'created']++;
            }
        });

        return $stats;
    }

    /**
     * Os candidatos a menos de `$maxDistanceM` de algum track.
     *
     * @template T of array{feature: OsmFeature, poi: mixed}
     *
     * @param  list<T>  $candidates
     * @return list<T>
     */
    private function nearRoute(array $candidates, Itinerary|Track $route, float $maxDistanceM): array
    {
        if ($candidates === []) {
            return [];
        }

        $lons = '{'.implode(',', array_map(fn (array $c) => sprintf('%.7F', $c['feature']->lon), $candidates)).'}';
        $lats = '{'.implode(',', array_map(fn (array $c) => sprintf('%.7F', $c['feature']->lat), $candidates)).'}';

        $trackIds = $route instanceof Track ? [$route->id] : $route->legs()->pluck('track_id')->all();

        // Linha em pedaços curtos: contra a linha inteira, cada sítio demorava muito.
        $rows = DB::select(<<<'SQL'
            WITH pieces AS MATERIALIZED (
                SELECT ST_Subdivide(ST_Force2D(geom), 64) AS geom FROM tracks WHERE id = ANY(?::bigint[])
            ), candidates AS MATERIALIZED (
                SELECT idx, ST_SetSRID(ST_MakePoint(lon, lat), 4326) AS location
                FROM unnest(?::float8[], ?::float8[]) WITH ORDINALITY AS p(lon, lat, idx)
            )
            SELECT c.idx
            FROM candidates c
            WHERE EXISTS (
                SELECT 1 FROM pieces a
                WHERE c.location && ST_Expand(a.geom, ? / 50000.0)
                  AND ST_DWithin(a.geom::geography, c.location::geography, ?)
            )
            ORDER BY c.idx
            SQL, ['{'.implode(',', $trackIds).'}', $lons, $lats, $maxDistanceM, $maxDistanceM]);

        return array_values(array_map(fn ($row) => $candidates[(int) $row->idx - 1], $rows));
    }
}
