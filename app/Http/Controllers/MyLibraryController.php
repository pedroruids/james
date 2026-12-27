<?php

namespace App\Http\Controllers;

use App\Http\Resources\TrackResource;
use App\Itineraries\ItineraryPresenter;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use App\Support\Search;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Os meus trilhos e rotas": os trilhos da pessoa, as rotas dela e as que
 * partilharam com ela, com o GPX de cada um para levar para o aparelho.
 */
class MyLibraryController extends Controller
{
    private const PER_PAGE = 30;

    /** Simplificação (graus, ~100 m) do desenho pequeno de cada trilho. */
    private const SHAPE_TOLERANCE = 0.001;

    public function __construct(private readonly ItineraryPresenter $presenter) {}

    /** `?ver=rotas` mostra as rotas; `?q=` procura pelo nome. */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $showItineraries = $request->string('ver')->toString() === 'rotas';
        $text = $request->string('q')->trim()->limit(100, '')->toString();

        return Inertia::render('my-library', [
            'view' => $showItineraries ? 'rotas' : 'trilhos',
            'q' => $text,
            'counts' => [
                'tracks' => $user->tracks()->count(),
                'itineraries' => $this->itinerariesOf($user)->count(),
            ],
            'tracks' => $showItineraries ? null : $this->tracks($request, $user, $text),
            'itineraries' => $showItineraries ? $this->itineraries($user, $text) : null,
        ]);
    }

    /**
     * @return array{data: list<array<mixed>>, prev: string|null, next: string|null}
     */
    private function tracks(Request $request, User $user, string $text): array
    {
        $page = Track::query()
            ->where('user_id', $user->id)
            ->when($text !== '', fn (Builder $q) => Search::whereContains($q, 'tracks.name', $text))
            ->withGeoJson(self::SHAPE_TOLERANCE)
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $tracks = collect($page->items());
        $itineraries = $this->itinerariesUsing($tracks->pluck('id'), $user);

        return $this->page($page, $tracks->map(fn (Track $track) => [
            ...(new TrackResource($track))->resolve($request),
            'itineraries' => $itineraries->get($track->id, []),
        ]));
    }

    /**
     * Em que rotas da pessoa entra cada trilho.
     *
     * @param  Collection<int, int>  $trackIds
     * @return Collection<int, list<array{slug: string, name: string}>>
     */
    private function itinerariesUsing(Collection $trackIds, User $user): Collection
    {
        return ItineraryTrack::query()
            ->whereIn('track_id', $trackIds)
            ->whereIn('itinerary_id', $this->itinerariesOf($user)->select('itineraries.id'))
            ->with('itinerary:id,slug,name')
            ->orderBy('itinerary_id')
            ->get()
            ->groupBy('track_id')
            ->map(fn (Collection $legs) => array_values($legs
                ->unique('itinerary_id')
                ->map(fn (ItineraryTrack $leg) => [
                    'slug' => $leg->itinerary->slug,
                    'name' => $leg->itinerary->name,
                ])
                ->all()));
    }

    /**
     * @return array{data: list<array<mixed>>, prev: string|null, next: string|null}
     */
    private function itineraries(User $user, string $text): array
    {
        $page = $this->itinerariesOf($user)
            ->when($text !== '', fn (Builder $q) => Search::whereContains($q, 'itineraries.name', $text))
            ->with(['user:id,name', 'legs.track:id,user_id,name,distance_m,visibility'])
            ->withTotals()
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return $this->page($page, collect($page->items())->map(fn (Itinerary $itinerary) => [
            ...$this->presenter->listItem($itinerary),
            'mine' => $itinerary->isOwnedBy($user),
            'can_plan' => Gate::forUser($user)->allows('update', $itinerary),
            'legs' => $this->legs($itinerary, $user),
        ]));
    }

    /**
     * Os dias e variantes, para descarregar um de cada vez: há aparelhos que
     * só leem o primeiro trilho de um GPX.
     *
     * @return list<array<string, mixed>>
     */
    private function legs(Itinerary $itinerary, User $user): array
    {
        $labels = $this->presenter->labels($itinerary->legs);

        return array_values($itinerary->legs
            ->map(fn (ItineraryTrack $leg) => [
                'id' => $leg->id,
                'label' => $labels[$leg->id],
                'name' => $leg->name ?? $leg->track->name,
                'distance_m' => $leg->track->distance_m,
                // O trilho pode ser privado de outra pessoa: aí só vai no GPX da rota.
                'track_id' => Gate::forUser($user)->allows('view', $leg->track) ? $leg->track_id : null,
            ])
            ->all());
    }

    /**
     * As rotas da pessoa e aquelas para que foi convidada.
     *
     * @return Builder<Itinerary>
     */
    private function itinerariesOf(User $user): Builder
    {
        return Itinerary::query()
            ->withoutOfficial()
            ->where(fn (Builder $q) => $q
                ->where('itineraries.user_id', $user->id)
                ->orWhere(fn (Builder $shared) => $shared->sharedWith($user)));
    }

    /**
     * @param  LengthAwarePaginator<int, covariant Itinerary|Track>  $page
     * @param  Collection<int, covariant array<mixed>>  $items
     * @return array{data: list<array<mixed>>, prev: string|null, next: string|null}
     */
    private function page(LengthAwarePaginator $page, Collection $items): array
    {
        return [
            'data' => array_values($items->all()),
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ];
    }
}
