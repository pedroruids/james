<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\TrackSegment;
use App\Routing\BRouter;
use App\Routing\RoutingException;
use App\Support\Bbox;
use App\Terrain\ElevationProvider;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use App\Tracks\TrackStatistics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editor de trilhos: desenhar à mão e reutilizar troços de outros trilhos.
 */
class TrackEditorController extends Controller
{
    /** Simplificação (graus, ~5 m) dos trilhos mostrados para reutilizar. */
    private const CANDIDATE_TOLERANCE = 0.00005;

    /** Retas mais compridas do que isto ficam sem perfil na pré-visualização. */
    private const ELEVATION_MAX_M = 50_000.0;

    public function create(Request $request, BRouter $router): Response
    {
        $itinerary = $this->itinerary($request, $request->query('rota'));
        $kind = $request->query('tipo') === ItineraryTrack::KIND_OPTIONAL
            ? ItineraryTrack::KIND_OPTIONAL
            : ItineraryTrack::KIND_STAGE;

        return Inertia::render('tracks/editor', [
            'activityTypes' => ActivityType::options(),
            'itinerary' => $itinerary ? [
                'slug' => $itinerary->slug,
                'name' => $itinerary->name,
                'activity_type' => $itinerary->activity_type->value,
                'visibility' => $itinerary->visibility->value,
                'kind' => $kind,
            ] : null,
            'initialBbox' => $this->initialBbox($request, $itinerary),
            'routing' => [
                'available' => $router->available(),
                'profile' => BRouter::profileFor($itinerary?->activity_type),
                'profiles' => [
                    ['value' => 'hiking-mountain', 'label' => 'A pé'],
                    ['value' => 'trekking', 'label' => 'Bicicleta (trekking, gravel)'],
                    ['value' => 'mtb', 'label' => 'BTT'],
                    ['value' => 'fastbike', 'label' => 'Estrada'],
                ],
            ],
        ]);
    }

    /**
     * GET tracks/editor/encaixe?from=lon,lat&to=lon,lat&profile=...: caminho
     * entre dois pontos seguindo os trilhos e estradas do OpenStreetMap.
     */
    public function snap(Request $request, BRouter $router): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'string'],
            'to' => ['required', 'string'],
            'profile' => ['required', Rule::in(BRouter::PROFILES)],
        ]);

        $from = $this->lonLat($data['from'], 'from');
        $to = $this->lonLat($data['to'], 'to');

        try {
            $coordinates = $router->route([$from, $to], $data['profile']);
        } catch (RoutingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $distance = 0.0;
        for ($i = 1; $i < count($coordinates); $i++) {
            $distance += TrackStatistics::haversine(
                new TrackPoint(lat: $coordinates[$i - 1][1], lon: $coordinates[$i - 1][0]),
                new TrackPoint(lat: $coordinates[$i][1], lon: $coordinates[$i][0]),
            );
        }

        return response()->json([
            'coordinates' => $coordinates,
            'distance_m' => round($distance, 1),
        ]);
    }

    /**
     * GET tracks/editor/altitude?from=lon,lat&to=lon,lat: a reta entre dois
     * pontos, com um ponto a cada 25 m e a altitude do modelo de terreno,
     * para o perfil e a subida aparecerem antes de guardar.
     */
    public function elevation(Request $request, ElevationProvider $elevations): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'string'],
            'to' => ['required', 'string'],
        ]);

        $from = $this->lonLat($data['from'], 'from');
        $to = $this->lonLat($data['to'], 'to');

        $distance = TrackStatistics::haversine(
            new TrackPoint(lat: $from[1], lon: $from[0]),
            new TrackPoint(lat: $to[1], lon: $to[0]),
        );
        if ($distance > self::ELEVATION_MAX_M) {
            return response()->json(['coordinates' => null]);
        }

        $points = TrackComposer::densify([$from, $to], TrackComposer::DENSIFY_STEP_M);
        $values = $elevations->elevations($points);

        if (array_filter($values, fn (?float $e) => $e !== null) === []) {
            return response()->json(['coordinates' => null]);
        }

        return response()->json([
            'coordinates' => array_map(
                fn (array $p, ?float $e) => $e === null ? $p : [$p[0], $p[1], round($e, 1)],
                $points,
                $values,
            ),
        ]);
    }

    /**
     * GET tracks/editor/trilhos?bbox=...: trilhos que se podem reutilizar.
     */
    public function candidates(Request $request): JsonResponse
    {
        $bbox = Bbox::fromQuery($request->query('bbox'))
            ?? throw ValidationException::withMessages(['bbox' => 'Indica a caixa do mapa.']);

        $userId = $request->user()->id;

        $tracks = Track::query()
            ->visibleTo($request->user())
            ->inBbox($bbox)
            ->withGeoJson(self::CANDIDATE_TOLERANCE)
            ->with('user:id,name')
            ->orderByRaw('user_id = ? DESC', [$userId])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (Track $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'author' => $t->user->name,
                'mine' => $t->user_id === $userId,
                'distance_m' => $t->distance_m,
                'geometry' => $t->geoJsonGeometry(),
            ]);

        return response()->json(['data' => $tracks]);
    }

    /**
     * GET tracks/editor/troco?track=1&from=lon,lat&to=lon,lat: parte de um
     * trilho entre dois pontos, no sentido do primeiro para o segundo.
     */
    public function slice(Request $request, TrackSlicer $slicer): JsonResponse
    {
        $data = $request->validate([
            'track' => ['required', 'integer'],
            'from' => ['required', 'string'],
            'to' => ['required', 'string'],
        ]);

        $track = Track::query()->visibleTo($request->user())->whereKey((int) $data['track'])->first()
            ?? throw ValidationException::withMessages(['track' => 'Esse trilho não existe ou é privado.']);

        try {
            $slice = $slicer->slice($track, $this->lonLat($data['from'], 'from'), $this->lonLat($data['to'], 'to'));
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['track' => $e->getMessage()]);
        }

        return response()->json([
            'track_id' => $slice->trackId,
            'from_fraction' => $slice->fromFraction,
            'to_fraction' => $slice->toFraction,
            'reversed' => $slice->reversed(),
            'distance_m' => $slice->distanceM,
            'coordinates' => $slice->coordinates(),
        ]);
    }

    public function store(Request $request, TrackComposer $composer): RedirectResponse
    {
        $lon = ['required', 'numeric', 'between:-180,180'];
        $lat = ['required', 'numeric', 'between:-90,90'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            'itinerary' => ['nullable', 'string'],
            'kind' => ['nullable', Rule::in([ItineraryTrack::KIND_STAGE, ItineraryTrack::KIND_OPTIONAL])],
            'segments' => ['required', 'array', 'min:1', 'max:200'],
            'segments.*.kind' => ['required', Rule::in([TrackSegment::KIND_DRAWN, TrackSegment::KIND_REUSED])],
            'segments.*.points' => ['exclude_unless:segments.*.kind,drawn', 'required', 'array', 'min:1', 'max:5000'],
            'segments.*.points.*' => ['array', 'size:2'],
            'segments.*.points.*.0' => $lon,
            'segments.*.points.*.1' => $lat,
            'segments.*.track_id' => ['exclude_unless:segments.*.kind,reused', 'required', 'integer'],
            'segments.*.from' => ['exclude_unless:segments.*.kind,reused', 'required', 'array', 'size:2'],
            'segments.*.from.0' => ['exclude_unless:segments.*.kind,reused', ...$lon],
            'segments.*.from.1' => ['exclude_unless:segments.*.kind,reused', ...$lat],
            'segments.*.to' => ['exclude_unless:segments.*.kind,reused', 'required', 'array', 'size:2'],
            'segments.*.to.0' => ['exclude_unless:segments.*.kind,reused', ...$lon],
            'segments.*.to.1' => ['exclude_unless:segments.*.kind,reused', ...$lat],
        ], attributes: ['name' => 'nome', 'segments' => 'troços']);

        $itinerary = $this->itinerary($request, $data['itinerary'] ?? null);

        $segments = array_map(fn (array $s) => $s['kind'] === TrackSegment::KIND_REUSED
            ? [
                'kind' => TrackSegment::KIND_REUSED,
                'track_id' => (int) $s['track_id'],
                'from' => [(float) $s['from'][0], (float) $s['from'][1]],
                'to' => [(float) $s['to'][0], (float) $s['to'][1]],
            ]
            : [
                'kind' => TrackSegment::KIND_DRAWN,
                'points' => array_values(array_map(fn (array $p) => [(float) $p[0], (float) $p[1]], $s['points'])),
            ], array_values($data['segments']));

        try {
            $track = $composer->compose($request->user(), $segments, [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'activity_type' => $data['activity_type'],
                'visibility' => $data['visibility'],
            ]);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['segments' => $e->getMessage()]);
        }

        if ($itinerary) {
            $itinerary->addLeg($track, $data['kind'] ?? ItineraryTrack::KIND_STAGE);

            return to_route('itineraries.edit', $itinerary);
        }

        return to_route('tracks.show', $track);
    }

    /**
     * A rota (minha) à qual o trilho novo vai ser acrescentado.
     */
    private function itinerary(Request $request, mixed $slug): ?Itinerary
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $itinerary = Itinerary::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('update', $itinerary);

        return $itinerary;
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function lonLat(string $value, string $field): array
    {
        $parts = explode(',', $value);

        if (count($parts) !== 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])
            || abs((float) $parts[0]) > 180 || abs((float) $parts[1]) > 90) {
            throw ValidationException::withMessages([$field => 'Usa lon,lat.']);
        }

        return [(float) $parts[0], (float) $parts[1]];
    }

    /**
     * Onde abrir o mapa: a rota, ou os trilhos do utilizador.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function initialBbox(Request $request, ?Itinerary $itinerary): ?array
    {
        $query = $itinerary
            ? 'SELECT ST_XMin(e) w, ST_YMin(e) s, ST_XMax(e) e, ST_YMax(e) n FROM (SELECT ST_Extent(t.geom) e FROM tracks t JOIN itinerary_tracks it ON it.track_id = t.id WHERE it.itinerary_id = ?) x'
            : 'SELECT ST_XMin(e) w, ST_YMin(e) s, ST_XMax(e) e, ST_YMax(e) n FROM (SELECT ST_Extent(geom) e FROM tracks WHERE user_id = ?) x';

        $row = (array) DB::selectOne($query, [$itinerary->id ?? $request->user()->id]);

        if (($row['w'] ?? null) === null) {
            return null;
        }

        return [(float) $row['w'], (float) $row['s'], (float) $row['e'], (float) $row['n']];
    }
}
