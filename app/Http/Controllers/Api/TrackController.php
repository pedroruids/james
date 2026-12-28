<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tracks\StoreTrackRequest;
use App\Http\Resources\TrackResource;
use App\Itineraries\RouteRecordings;
use App\Models\ItineraryEntry;
use App\Models\ItineraryRecording;
use App\Models\Track;
use App\Support\Bbox;
use App\Support\Search;
use App\Tracks\TrackFilters;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TrackController extends Controller
{
    public function __construct(private readonly RouteRecordings $recordings) {}

    /**
     * GET /api/tracks?bbox=oeste,sul,este,norte&activity=mtb,gravel&q=texto&mine=1&sort=recent|shortest|longest
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bbox = Bbox::fromQuery($request->query('bbox'));

        $tracks = Track::query()
            ->visibleTo($request->user())
            ->when($bbox, fn ($q) => $q->inBbox($bbox))
            ->unless($request->boolean('caminhos', true), fn ($q) => TrackFilters::withoutCaminhos($q))
            ->when($request->string('activity')->isNotEmpty(), fn ($q) => $q
                ->whereIn('activity_type', $request->string('activity')->explode(',')->all()))
            ->when($request->string('q')->trim()->isNotEmpty(), fn ($q) => $q
                ->where('name', 'ilike', Search::contains($request->string('q')->toString())))
            ->when($request->boolean('mine'), fn ($q) => $q->where('user_id', $request->user()->id ?? 0)
                ->with(['recording.itinerary:id,slug,name', 'recording.leg:id,day']))
            ->withGeoJson(0.0001)
            ->with('user:id,name')
            ->withCount('seals')
            ->when(
                in_array($request->query('sort'), ['shortest', 'longest'], true),
                fn ($q) => $q->orderBy('distance_m', $request->query('sort') === 'longest' ? 'desc' : 'asc')->orderBy('id'),
                fn ($q) => $q->latest()->latest('id'),
            )
            ->paginate(min((int) $request->query('per_page', 50), 200));

        return TrackResource::collection($tracks);
    }

    /**
     * GET /api/tracks/{id}: trilho com a geometria completa (lon, lat, altitude).
     */
    public function show(Request $request, int $track): TrackResource
    {
        $model = Track::query()->withGeoJson()->with('user:id,name')->findOrFail($track);

        Gate::forUser($request->user())->authorize('view', $model);

        return (new TrackResource($model))->additional(['meta' => [
            'seals' => $model->sealSummary($request->user(), withNames: true),
            'can_seal' => $request->user()?->can('seal', $model) ?? false,
        ]]);
    }

    /**
     * POST /api/tracks: gravação da app ou ficheiro GPX, FIT ou TCX. Com `client_ref`
     * (uuid), reenviar depois de uma falha de rede devolve o trilho já guardado. Com
     * `itinerary` (slug) e `leg_id`, fica no dia dessa rota em vez de entrar solto no feed.
     */
    public function store(StoreTrackRequest $request, TrackImporter $importer): JsonResponse
    {
        $user = $request->user();
        $extra = $request->validate([
            'client_ref' => ['nullable', 'uuid'],
            'itinerary' => ['nullable', 'required_with:leg_id', 'string'],
            'leg_id' => ['nullable', 'required_with:itinerary', 'integer'],
        ]);
        $ref = $extra['client_ref'] ?? null;
        $existing = $ref ? $user->tracks()->where('client_ref', $ref)->first() : null;

        if ($existing) {
            return response()->json(['data' => $this->saved($existing)]);
        }

        $leg = isset($extra['leg_id']) ? $this->recordings->leg($user, $extra['itinerary'], (int) $extra['leg_id']) : null;

        try {
            $track = DB::transaction(function () use ($request, $importer, $user, $ref, $leg) {
                $track = $importer->import($user, $request->file('file'), $request->safe()->except('file'));
                $track->forceFill(['client_ref' => $ref])->save();

                if ($leg) {
                    $this->recordings->link($track, $leg);
                } else {
                    ItineraryEntry::forTrack($track);
                }

                return $track;
            });
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->saved($track)], 201);
    }

    /**
     * PATCH /api/tracks/{id}: mudar o nome, a atividade ou quem o vê.
     */
    public function update(Request $request, Track $track): JsonResponse
    {
        Gate::authorize('update', $track);

        $track->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:250'],
            'activity_type' => ['sometimes', 'required', Rule::enum(ActivityType::class)],
            'visibility' => ['sometimes', 'required', Rule::enum(Visibility::class)],
        ], attributes: ['name' => 'nome', 'activity_type' => 'atividade', 'visibility' => 'visibilidade']));

        // Os trilhos que estavam fora do feed entram quando são publicados.
        if ($track->wasChanged('visibility') && $track->visibility === Visibility::Public
            && ! $track->segments()->exists()
            && ! ItineraryEntry::query()->where('track_id', $track->id)->exists()) {
            ItineraryEntry::forTrack($track);
        }

        return response()->json(['data' => $this->saved($track)]);
    }

    /**
     * GET /api/tracks/{id}/matches: a que dia das minhas rotas pode pertencer.
     */
    public function matches(Request $request, Track $track): JsonResponse
    {
        Gate::authorize('update', $track);

        return response()->json(['data' => $this->recordings->matches($track, $request->user())]);
    }

    /**
     * PUT /api/tracks/{id}/itinerary: guardar o trilho no dia de uma rota.
     */
    public function link(Request $request, Track $track): JsonResponse
    {
        Gate::authorize('update', $track);

        $data = $request->validate(['itinerary' => ['required', 'string'], 'leg_id' => ['required', 'integer']]);
        $this->recordings->link($track, $this->recordings->leg($request->user(), $data['itinerary'], (int) $data['leg_id']));

        return response()->json(['data' => $this->saved($track)]);
    }

    /**
     * DELETE /api/tracks/{id}/itinerary: volta a ser um trilho solto.
     */
    public function unlink(Track $track): Response
    {
        Gate::authorize('update', $track);

        ItineraryRecording::query()->where('track_id', $track->id)->delete();

        return response()->noContent();
    }

    /**
     * O que a app precisa de saber de um trilho acabado de guardar (sem geometria).
     *
     * @return array<string, mixed>
     */
    private function saved(Track $track): array
    {
        return [
            'id' => $track->id,
            'name' => $track->name,
            'activity_type' => $track->activity_type->value,
            'visibility' => $track->visibility->value,
            'distance_m' => $track->distance_m,
            'elevation_gain_m' => $track->elevation_gain_m,
            'duration_s' => $track->duration_s,
            'started_at' => $track->started_at?->toIso8601String(),
        ];
    }
}
