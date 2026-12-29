<?php

namespace App\Itineraries;

use App\Enums\CaminhoKind;
use App\Enums\TravelMode;
use App\Models\Caminho;
use App\Models\CaminhoPoint;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use App\Osm\OsmRoute;
use App\Osm\OsmRouteGraph;
use App\Terrain\ElevationProvider;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\ParsedTrack;
use App\Tracks\TrackImporter;
use App\Tracks\TrackPoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cria ou atualiza um Caminho a partir da sua configuração (ver
 * database/data/caminhos): os textos e os pontos, e um plano de etapas por
 * modo, cortado do traçado do OpenStreetMap.
 *
 * @phpstan-import-type Text from Caminho
 *
 * @phpstan-type Place array{name?: string, to?: string, lon: float, lat: float}
 * @phpstan-type Detour array{from: Place, to: Place, line: list<array{0: float, 1: float}>}
 * @phpstan-type Plan array{activity_type: string, stages: list<Place>, detours?: list<Detour>}
 * @phpstan-type Point array{
 *     kind: string, title: string, body: string, lon: float, lat: float,
 *     mode?: string, category?: string, source_url?: string, confirmed?: bool,
 * }
 * @phpstan-type CaminhoConfig array{
 *     osm_relations: list<int>,
 *     osm_roles?: list<string>,
 *     kind?: string,
 *     name: string,
 *     starts_at: string,
 *     ends_at: string,
 *     summary: string,
 *     best_season: string|null,
 *     position: int,
 *     start: Place,
 *     plans: array<string, Plan>,
 *     story: list<Text>,
 *     guide: array<string, list<Text>>,
 *     points: list<Point>,
 * }
 */
class CaminhoImporter
{
    /** Distância máxima (m) entre uma localidade e o traçado. */
    public const MAX_OFFSET_M = 1500.0;

    /** Conta do james, dona dos planos oficiais. Ninguém entra com ela. */
    public const OWNER_EMAIL = 'caminhos@james.invalid';

    private const DENSIFY_STEP_M = 25.0;

    private const CREDIT = 'Traçado © contribuidores do OpenStreetMap (ODbL).';

    public function __construct(
        private readonly TrackImporter $tracks,
        private readonly GpxWriter $gpx,
        private readonly ElevationProvider $elevations,
    ) {}

    /**
     * Textos e pontos do Caminho. Não mexe nos planos.
     *
     * @param  CaminhoConfig  $config
     */
    public function content(string $slug, array $config): Caminho
    {
        return DB::transaction(function () use ($slug, $config) {
            $caminho = Caminho::query()->firstOrNew(['slug' => $slug]);
            $caminho->slug = $slug;
            $caminho->fill([
                'kind' => $config['kind'] ?? CaminhoKind::Santiago->value,
                'name' => $config['name'],
                'starts_at' => $config['starts_at'],
                'ends_at' => $config['ends_at'],
                'summary' => $config['summary'],
                'best_season' => $config['best_season'],
                'position' => $config['position'],
                'story' => $config['story'],
                'guide' => $config['guide'],
            ])->save();

            $caminho->points()->delete();
            foreach ($config['points'] as $point) {
                $row = new CaminhoPoint;
                $row->forceFill([
                    'caminho_id' => $caminho->id,
                    'kind' => $point['kind'],
                    'mode' => $point['mode'] ?? null,
                    'title' => $point['title'],
                    'body' => $point['body'],
                    'category' => $point['category'] ?? null,
                    'source_url' => $point['source_url'] ?? null,
                    'confirmed' => $point['confirmed'] ?? true,
                    // Só números formatados por nós.
                    // @phpstan-ignore argument.type
                    'location' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%.7F, %.7F), 4326)', $point['lon'], $point['lat'])),
                ])->save();
            }

            return $caminho;
        });
    }

    /**
     * Planos de etapas, um por modo. Um plano que já existe fica com o mesmo
     * endereço, avaliações e carimbos; só as etapas são refeitas.
     *
     * @param  CaminhoConfig  $config
     * @param  list<OsmRoute>  $routes
     * @return list<Itinerary>
     */
    public function plans(Caminho $caminho, array $config, array $routes): array
    {
        $graph = new OsmRouteGraph($routes);

        // As linhas ficam prontas (com altitude) antes de abrir a transação.
        $prepared = [];
        foreach ($config['plans'] as $mode => $plan) {
            $places = [$config['start'], ...$plan['stages']];
            $line = $graph->line(array_map(fn (array $p) => [(float) $p['lon'], (float) $p['lat']], $places));

            if ($line === null || count($line) < 2) {
                throw new RuntimeException('O traçado do OpenStreetMap não liga todas as etapas.');
            }

            $prepared[$mode] = $this->stages(self::withDetours($line, $plan['detours'] ?? []), $places);
        }

        /** @var list<string> $files ficheiros a apagar depois de gravar */
        $files = [];

        $plans = DB::transaction(function () use ($caminho, $config, $prepared, &$files) {
            $owner = $this->owner();
            $plans = [];

            foreach ($prepared as $mode => $stages) {
                $plans[] = $this->plan($owner, $caminho, TravelMode::from($mode), $config['plans'][$mode]['activity_type'], $stages, $files);
            }

            return $plans;
        });

        Storage::disk(config('james.tracks_disk'))->delete($files);

        return $plans;
    }

    /**
     * @param  list<array{from: string, to: string, points: list<TrackPoint>}>  $stages
     * @param  list<string>  $files
     */
    private function plan(User $owner, Caminho $caminho, TravelMode $mode, string $activity, array $stages, array &$files): Itinerary
    {
        $itinerary = $caminho->plan($mode) ?? new Itinerary;
        $name = $caminho->name.' '.mb_strtolower($mode->label());

        $itinerary->fill([
            'name' => $name,
            'description' => $caminho->summary.' '.self::CREDIT,
            'activity_type' => $activity,
            'visibility' => 'public',
        ]);
        $itinerary->forceFill([
            'user_id' => $owner->id,
            'caminho_id' => $caminho->id,
            'mode' => $mode,
        ])->save();

        $old = $itinerary->legs()->pluck('track_id');
        $itinerary->legs()->delete();

        foreach ($stages as $i => $stage) {
            $day = $i + 1;
            $label = "{$name} · Etapa {$day}: {$stage['from']} → {$stage['to']}";

            $contents = $this->gpx->write($label, [[
                'name' => $label,
                'type' => $activity,
                'coordinates' => TrackComposer::coordinates($stage['points']),
            ]], creditOsm: true);

            $track = $this->tracks->store($owner, new ParsedTrack('gpx', $stage['points'], $label), $contents, [
                'name' => $label,
                'description' => "Etapa {$day} do {$name}, de {$stage['from']} a {$stage['to']}. ".self::CREDIT,
                'activity_type' => $activity,
                'visibility' => 'public',
            ]);

            $itinerary->addLeg($track, ItineraryTrack::KIND_STAGE, name: "{$stage['from']} → {$stage['to']}");
        }

        // Os trilhos antigos que alguém já tem na sua rota ficam onde estão.
        $unused = Track::query()
            ->whereIn('id', $old)
            ->whereNotIn('id', ItineraryTrack::query()->select('track_id'))
            ->get();
        foreach ($unused as $track) {
            $files[] = $track->source_path;
            $track->delete();
        }

        return $itinerary->refresh();
    }

    private function owner(): User
    {
        $owner = User::query()->where('email', self::OWNER_EMAIL)->first();

        if ($owner === null) {
            $owner = new User(['name' => 'james', 'email' => self::OWNER_EMAIL, 'password' => Str::random(64)]);
            $owner->save();
        }

        return $owner;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $line
     * @param  list<Place>  $places
     * @return list<array{from: string, to: string, points: list<TrackPoint>}>
     */
    private function stages(array $line, array $places): array
    {
        $cuts = self::cuts($line, $places);
        $stages = [];

        for ($i = 1; $i < count($places); $i++) {
            $stages[] = [
                'from' => self::placeName($places[$i - 1]),
                'to' => self::placeName($places[$i]),
                'points' => $this->points(array_slice($line, $cuts[$i - 1], $cuts[$i] - $cuts[$i - 1] + 1)),
            ];
        }

        return $stages;
    }

    /**
     * Troca os troços do traçado que têm desvio (ex.: pela estrada, de bicicleta).
     *
     * @param  list<array{0: float, 1: float}>  $line
     * @param  list<Detour>  $detours
     * @return list<array{0: float, 1: float}>
     */
    public static function withDetours(array $line, array $detours): array
    {
        foreach ($detours as $detour) {
            [$from, $to] = self::cuts($line, [$detour['from'], $detour['to']]);

            $line = [
                ...array_slice($line, 0, $from + 1),
                ...$detour['line'],
                ...array_slice($line, $to),
            ];
        }

        return $line;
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
