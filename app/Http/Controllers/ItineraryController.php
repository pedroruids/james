<?php

namespace App\Http\Controllers;

use App\Courses\CoursePlaces;
use App\Enums\ActivityType;
use App\Enums\FeedVisibility;
use App\Enums\ItineraryVisibility;
use App\Itineraries\DayPlan;
use App\Itineraries\Ebike;
use App\Itineraries\GpxWriter;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\RouteHeader;
use App\Itineraries\ShareLinkAccess;
use App\Models\Itinerary;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Support\Search;
use App\Tracks\TrackPlaces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ItineraryController extends Controller
{
    /** Trilhos com que uma rota pode ser criada de uma vez. */
    private const MAX_TRACKS = 100;

    public function __construct(private ItineraryPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $text = $request->string('q')->trim()->limit(100, '')->toString();

        $itineraries = Itinerary::query()
            ->visibleTo($request->user())
            ->withoutOfficial()
            ->when($text !== '', fn (Builder $q) => Search::whereContains($q, 'itineraries.name', $text))
            ->with('user:id,name')
            ->withTotals()
            ->withCount('seals')
            ->latest()
            ->paginate(24)
            ->withQueryString();

        return Inertia::render('itineraries/index', [
            'itineraries' => $itineraries->through(fn (Itinerary $i) => $this->presenter->listItem($i)),
            'q' => $text ?: null,
        ]);
    }

    /**
     * Com `?trilhos=3,7,9` (escolhidos em "Explorar trilhos"), a rota nasce já com eles.
     */
    public function create(Request $request): Response
    {
        $ids = $request->string('trilhos')->explode(',')
            ->filter(fn (string $id) => ctype_digit($id) && strlen($id) <= 18)
            ->map(fn (string $id) => (int) $id)
            ->unique();

        return Inertia::render('itineraries/create', [
            'activityTypes' => ActivityType::options(),
            'tracks' => $this->visibleTracks($request, $ids)
                ->map(fn (Track $t) => $t->only(['id', 'name', 'distance_m', 'activity_type', 'visibility'])),
        ]);
    }

    public function store(Request $request, TrackPlaces $places): RedirectResponse
    {
        $data = $this->validated($request);
        $request->validate([
            'tracks' => ['sometimes', 'array', 'max:'.self::MAX_TRACKS],
            'tracks.*' => ['integer'],
        ], ['tracks.max' => 'Uma rota pode começar com :max trilhos, no máximo.']);
        $ids = $request->collect('tracks')->map(fn (mixed $id) => (int) $id)->values()->unique();

        $tracks = $this->visibleTracks($request, $ids);

        if ($tracks->count() !== $ids->count()) {
            throw ValidationException::withMessages(['tracks' => 'Um dos trilhos já não existe ou é privado. Volta à lista e escolhe outra vez.']);
        }

        $itinerary = DB::transaction(function () use ($request, $data, $tracks, $places) {
            $itinerary = $request->user()->itineraries()->create($data);
            $tracks->each(fn (Track $track) => $places->copyTo($itinerary, $track, $request->user(), $itinerary->addLeg($track)));

            return $itinerary;
        });

        return to_route('itineraries.edit', $itinerary);
    }

    public function show(Request $request, Itinerary $itinerary, ShareLinkAccess $links, DayPlan $plan, RouteHeader $header): Response|RedirectResponse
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
            'header' => $header->for($itinerary, $user),
            'canEdit' => $canEdit,
            'canPost' => $canPost,
            // Onde se dorme e come: só para o dono e os convidados.
            'stops' => $user?->can('viewPlan', $itinerary) ? $plan->stops($itinerary) : null,
            // Para avisar dos dias em que a bateria não chega.
            'ebike' => $user?->can('viewPlan', $itinerary) ? Ebike::of($itinerary) : null,
            'membership' => $user ? $itinerary->members()->where('user_id', $user->id)->first(['id', 'role']) : null,
            // Quem faz a rota e quem já começou.
            'crew' => $this->presenter->crew($itinerary, $user),
            'canStart' => $user?->can('start', $itinerary) ?? false,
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

        return to_route('library', ['ver' => 'rotas']);
    }

    /**
     * GPX da rota completa: um <trk> por dia e por variante, e os sítios do plano.
     */
    public function download(Request $request, Itinerary $itinerary, GpxWriter $writer, ShareLinkAccess $links, CoursePlaces $places): HttpResponse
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
            $tracks[] = [
                'name' => $labels[$leg->id].' · '.($leg->name ?? $leg->track->name),
                'type' => $leg->kind,
                'coordinates' => $geometries[$leg->track_id]->coordinates(),
            ];
        }

        $fromOsm = $itinerary->caminho_id !== null || $itinerary->source_itinerary_id !== null;
        $gpx = $writer->write($itinerary->name, $tracks, creditOsm: $fromOsm, places: array_column($places->all($itinerary, $request->user()), 'place'));

        return response($gpx, 200, [
            'Content-Type' => 'application/gpx+xml',
            'Content-Disposition' => 'attachment; filename="'.$itinerary->slug.'.gpx"',
        ]);
    }

    /**
     * Os trilhos que a pessoa pode ver, pela ordem pedida.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, Track>
     */
    private function visibleTracks(Request $request, Collection $ids): Collection
    {
        $tracks = Track::query()->visibleTo($request->user())->whereKey($ids->all())->get()->keyBy('id');

        return $ids->map(fn (int $id) => $tracks->get($id))->filter()->values();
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
