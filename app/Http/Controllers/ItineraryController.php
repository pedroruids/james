<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Itineraries\GpxWriter;
use App\Itineraries\ItineraryPresenter;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\PoiCategory;
use App\Models\Track;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ItineraryController extends Controller
{
    public function __construct(private ItineraryPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $itineraries = Itinerary::query()
            ->visibleTo($request->user())
            ->with('user:id,name')
            ->withCount([
                'legs as stages_count' => fn ($q) => $q->where('kind', ItineraryTrack::KIND_STAGE),
                'legs as optional_count' => fn ($q) => $q->where('kind', ItineraryTrack::KIND_OPTIONAL),
            ])
            ->selectSub(
                ItineraryTrack::query()
                    ->join('tracks', 'tracks.id', '=', 'itinerary_tracks.track_id')
                    ->whereColumn('itinerary_tracks.itinerary_id', 'itineraries.id')
                    ->where('itinerary_tracks.kind', ItineraryTrack::KIND_STAGE)
                    ->selectRaw('COALESCE(SUM(tracks.distance_m), 0)'),
                'distance_m',
            )
            ->latest()
            ->paginate(24);

        return Inertia::render('itineraries/index', [
            'itineraries' => $itineraries->through(fn (Itinerary $i) => [
                ...$this->presenter->summary($i),
                'stages_count' => (int) $i->getAttribute('stages_count'),
                'optional_count' => (int) $i->getAttribute('optional_count'),
                'distance_m' => (float) $i->getAttribute('distance_m'),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('itineraries/create', [
            'activityTypes' => ActivityType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $itinerary = $request->user()->itineraries()->create($this->validated($request));

        return to_route('itineraries.edit', $itinerary);
    }

    public function show(Request $request, Itinerary $itinerary): Response
    {
        Gate::authorize('view', $itinerary);

        return Inertia::render('itineraries/show', [
            'itinerary' => $this->presenter->full($itinerary),
            'canEdit' => $request->user()?->can('update', $itinerary) ?? false,
            'ratings' => $itinerary->ratingSummary($request->user()),
            'canRate' => $request->user()?->can('rate', $itinerary) ?? false,
        ]);
    }

    /**
     * Planeador: tracks da rota, mapa e feed.
     */
    public function edit(Request $request, Itinerary $itinerary): Response
    {
        Gate::authorize('update', $itinerary);

        return Inertia::render('itineraries/edit', [
            'itinerary' => $this->presenter->full($itinerary),
            'activityTypes' => ActivityType::options(),
            'poiCategories' => PoiCategory::query()->orderBy('group')->orderBy('name')
                ->get(['id', 'name', 'group']),
            // Tracks que podem ser reutilizados: os meus primeiro, depois os públicos.
            'availableTracks' => Track::query()
                ->visibleTo($request->user())
                ->orderByRaw('user_id = ? DESC', [$request->user()->id])
                ->latest()
                ->limit(200)
                ->get(['id', 'name', 'user_id', 'distance_m', 'elevation_gain_m'])
                ->map(fn (Track $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'mine' => $t->user_id === $request->user()->id,
                    'distance_m' => $t->distance_m,
                    'elevation_gain_m' => $t->elevation_gain_m,
                ]),
            'maxUploadKb' => config('james.max_upload_kb'),
        ]);
    }

    public function update(Request $request, Itinerary $itinerary): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $itinerary->update($this->validated($request));

        return back();
    }

    public function destroy(Itinerary $itinerary): RedirectResponse
    {
        Gate::authorize('delete', $itinerary);

        // Os tracks continuam a existir: só a rota e o feed são apagados.
        $itinerary->delete();

        return to_route('itineraries.index');
    }

    /**
     * GPX da rota completa: um <trk> por dia e por variante.
     */
    public function download(Itinerary $itinerary, GpxWriter $writer): HttpResponse
    {
        Gate::authorize('view', $itinerary);

        $labels = $this->presenter->labels($itinerary->legs()->get());
        $geometries = Track::query()
            ->whereIn('id', $itinerary->legs()->pluck('track_id'))
            ->withGeoJson()
            ->get()
            ->keyBy('id');

        $tracks = [];
        foreach ($itinerary->legs()->with('track')->get() as $leg) {
            $geometry = $geometries[$leg->track_id]->geoJsonGeometry();
            $tracks[] = [
                'name' => $labels[$leg->id].' · '.($leg->name ?? $leg->track->name),
                'type' => $leg->kind,
                'coordinates' => $this->coordinates($geometry['coordinates'] ?? []),
            ];
        }

        $gpx = $writer->write($itinerary->name, $tracks);

        return response($gpx, 200, [
            'Content-Type' => 'application/gpx+xml',
            'Content-Disposition' => 'attachment; filename="'.$itinerary->slug.'.gpx"',
        ]);
    }

    /**
     * @return list<list<float>>
     */
    private function coordinates(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $coordinates = [];
        foreach ($raw as $point) {
            if (is_array($point) && count($point) >= 2) {
                $coordinates[] = array_values(array_map('floatval', $point));
            }
        }

        return $coordinates;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'visibility' => ['required', Rule::enum(Visibility::class)],
        ], attributes: ['name' => 'nome', 'activity_type' => 'atividade', 'visibility' => 'visibilidade']);
    }
}
