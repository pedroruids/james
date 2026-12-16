<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\User;
use App\Osm\OsmRoute;
use App\Terrain\ElevationProvider;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\ParsedTrack;
use App\Tracks\TrackImporter;
use App\Tracks\TrackPoint;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cria uma rota com etapas a partir do traçado de um Caminho no
 * OpenStreetMap e de uma lista de localidades de fim de etapa
 * (ver database/data/caminhos).
 *
 * @phpstan-type Place array{name?: string, to?: string, lon: float, lat: float}
 * @phpstan-type CaminhoConfig array{
 *     osm_relation: int,
 *     name: string,
 *     description: string,
 *     activity_type: string,
 *     start: Place,
 *     stages: list<Place>,
 * }
 */
class CaminhoImporter
{
    /** Distância máxima (m) entre uma localidade e o traçado. */
    public const MAX_OFFSET_M = 1500.0;

    private const DENSIFY_STEP_M = 25.0;

    public function __construct(
        private readonly TrackImporter $tracks,
        private readonly GpxWriter $gpx,
        private readonly ElevationProvider $elevations,
    ) {}

    /**
     * @param  CaminhoConfig  $config
     */
    public function import(User $owner, array $config, OsmRoute $route): Itinerary
    {
        ['coordinates' => $line] = $route->chain();

        if (count($line) < 2) {
            throw new RuntimeException('A relação do OpenStreetMap não tem vias.');
        }

        $places = [$config['start'], ...$config['stages']];
        $cuts = self::cuts($line, $places);

        return DB::transaction(function () use ($owner, $config, $line, $places, $cuts) {
            $itinerary = new Itinerary([
                'name' => $config['name'],
                'description' => $config['description'],
                'activity_type' => $config['activity_type'],
                'visibility' => 'public',
            ]);
            $itinerary->forceFill(['user_id' => $owner->id])->save();

            for ($i = 1; $i < count($places); $i++) {
                $from = self::placeName($places[$i - 1]);
                $to = self::placeName($places[$i]);
                $slice = array_slice($line, $cuts[$i - 1], $cuts[$i] - $cuts[$i - 1] + 1);
                $points = $this->points($slice);
                $name = "{$config['name']} · Etapa {$i}: {$from} → {$to}";

                $contents = $this->gpx->write($name, [[
                    'name' => $name,
                    'type' => $config['activity_type'],
                    'coordinates' => TrackComposer::coordinates($points),
                ]]);

                $track = $this->tracks->store(
                    $owner,
                    new ParsedTrack('gpx', $points, $name),
                    $contents,
                    [
                        'name' => $name,
                        'description' => "Etapa {$i} do {$config['name']}, de {$from} a {$to}. Traçado © contribuidores do OpenStreetMap (ODbL).",
                        'activity_type' => $config['activity_type'],
                        'visibility' => 'public',
                    ],
                );

                $itinerary->addLeg($track, ItineraryTrack::KIND_STAGE, name: "{$from} → {$to}");
            }

            return $itinerary->refresh();
        });
    }

    /**
     * Índice do ponto do traçado onde fica cada localidade, sempre para a
     * frente (o Caminho pode passar duas vezes perto do mesmo sítio).
     *
     * @param  list<array{0: float, 1: float}>  $line
     * @param  list<Place>  $places
     * @return list<int>
     */
    public static function cuts(array $line, array $places): array
    {
        $cuts = [];
        $from = 0;

        foreach ($places as $place) {
            $best = INF;
            $index = $from;

            for ($i = $from; $i < count($line); $i++) {
                $d = OsmRoute::distance($line[$i], [(float) $place['lon'], (float) $place['lat']]);
                if ($d < $best) {
                    $best = $d;
                    $index = $i;
                }
            }

            if ($best > self::MAX_OFFSET_M) {
                throw new RuntimeException(sprintf(
                    '%s fica a %d m do traçado: confirma as coordenadas.',
                    self::placeName($place),
                    (int) round($best),
                ));
            }

            if ($cuts !== [] && $index <= $cuts[count($cuts) - 1]) {
                throw new RuntimeException(self::placeName($place).' aparece antes da etapa anterior no traçado.');
            }

            $cuts[] = $index;
            $from = $index;
        }

        return $cuts;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coordinates
     * @return list<TrackPoint>
     */
    private function points(array $coordinates): array
    {
        $dense = TrackComposer::densify($coordinates, self::DENSIFY_STEP_M);
        $elevations = $this->elevations->elevations($dense);

        return array_map(
            fn (array $c, ?float $e) => new TrackPoint(lat: $c[1], lon: $c[0], elevation: $e),
            $dense,
            $elevations,
        );
    }

    /**
     * @param  Place  $place
     */
    private static function placeName(array $place): string
    {
        return $place['to'] ?? $place['name'] ?? '?';
    }
}
