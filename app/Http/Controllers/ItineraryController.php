<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\FeedVisibility;
use App\Enums\ItineraryVisibility;
use App\Itineraries\DayPlan;
use App\Itineraries\GpxWriter;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\ShareLinkAccess;
use App\Models\Itinerary;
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
            ->withoutOfficial()
            ->with('user:id,name')
            ->withTotals()
            ->withCount('seals')
            ->latest()
            ->paginate(24);

        return Inertia::render('itineraries/index', [
            'itineraries' => $itineraries->through(fn (Itinerary $i) => $this->presenter->listItem($i)),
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

    public function show(Request $request, Itinerary $itinerary, ShareLinkAccess $links, DayPlan $plan): Response|RedirectResponse
    {
        // Os planos oficiais veem-se na página do Caminho.
        if ($itinerary->caminho && $itinerary->mode) {
            return to_route('caminhos.show', ['caminho' => $itinerary->caminho, 'modo' => $itinerary->mode->param()]);
        }

        $links->grantFromRequest($itinerary);
        Gate::authorize('view', $itinerary);

        $user = $request->user();
        $canEdit = $user?->can('update', $itinerary) ?? false;
        $canPost = $user?->can('post', $itinerary) ?? false;

        return Inertia::render('itineraries/show', [
            'itinerary' => $this->presenter->full($itinerary, $user),
            'canEdit' => $canEdit,
            'canPost' => $canPost,
            // Onde se dorme e come: só para o dono e os convidados.
            'stops' => $user?->can('viewPlan', $itinerary) ? $plan->stops($itinerary) : null,
            'membership' => $user ? $itinerary->members()->where('user_id', $user->id)->first(['id', 'role']) : null,
            'sharing' => $canEdit ? $this->presenter->sharing($itinerary) : null,
            'poiCategories' => $canPost ? PoiCategory::query()->orderBy('group')->orderBy('name')
                ->get(['id', 'name', 'group']) : [],
            'ratings' => $itinerary->ratingSummary($request->user()),
            'canRate' => $request->user()?->can('rate', $itinerary) ?? false,
            'seals' => $itinerary->sealSummary($user, withNames: true),
            'canSeal' => $user?->can('seal', $itinerary) ?? false,
        ]);
    }

    /**
     * Planeador: tracks da rota, mapa e feed.
     */
    public function edit(Request $request, Itinerary $itinerary): Response
    {
        Gate::authorize('update', $itinerary);

        return Inertia::render('itineraries/edit', [
            'itinerary' => $this->presenter->full($itinerary, $request->user()),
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
    public function download(Itinerary $itinerary, GpxWriter $writer, ShareLinkAccess $links): HttpResponse
    {
        $links->grantFromRequest($itinerary);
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

        $fromOsm = $itinerary->caminho_id !== null || $itinerary->source_itinerary_id !== null;
        $gpx = $writer->write($itinerary->name, $tracks, creditOsm: $fromOsm);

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
            'visibility' => ['required', Rule::enum(ItineraryVisibility::class)],
            'feed_visibility' => ['sometimes', Rule::enum(FeedVisibility::class)],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ], attributes: [
            'name' => 'nome',
            'activity_type' => 'atividade',
            'visibility' => 'visibilidade',
            'feed_visibility' => 'quem vê o feed',
            'starts_on' => 'data de início',
        ]);
    }
}
