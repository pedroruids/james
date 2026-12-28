<?php

namespace App\Http\Controllers;

use App\Itineraries\ItineraryPresenter;
use App\Itineraries\RoutesFeed;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página do feed: de um lado as rotas (minhas, partilhadas e públicas), do
 * outro as notas, POIs e fotos de todas ou da rota escolhida.
 */
class FeedController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly RoutesFeed $feed,
        private readonly ItineraryPresenter $presenter,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->validate([
            'origem' => ['nullable', Rule::in(RoutesFeed::SOURCES)],
            'rota' => ['nullable', 'string'],
        ]);
        $source = $filters['origem'] ?? null;

        $selected = null;
        if (! empty($filters['rota'])) {
            $selected = Itinerary::query()->where('slug', $filters['rota'])->firstOrFail();
            Gate::authorize('viewFeed', $selected);
        }

        $memberIds = $this->feed->memberIds($user);

        $seen = fn ($q) => $q->seenBy($user);

        // As públicas só aparecem na lista se tiverem alguma coisa no feed.
        $itineraries = $this->feed->itineraries($user, $source)
            ->where(fn (Builder $q) => $q
                ->where('itineraries.user_id', $user->id)
                ->orWhereIn('itineraries.id', $memberIds)
                ->orWhereHas('entries', $seen))
            ->withTotals()
            ->with('user:id,name')
            ->withCount(['entries' => $seen])
            ->withMax(['entries' => $seen], 'created_at')
            ->orderByRaw('entries_max_created_at DESC NULLS LAST')
            ->latest('updated_at')
            ->limit(60)
            ->get();

        $entries = $this->feed->entries($user, $selected, $source)
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('feed', [
            'filters' => ['origem' => $source, 'rota' => $selected?->slug],
            'itineraries' => $itineraries->map(fn (Itinerary $i) => [
                ...$this->presenter->listItem($i),
                'source' => $this->feed->sourceOf($i, $user, $memberIds),
                'entries_count' => (int) $i->getAttribute('entries_count'),
                'last_activity_at' => $i->getAttribute('entries_max_created_at')
                    ? (string) $i->getAttribute('entries_max_created_at')
                    : null,
            ])->values(),
            'selected' => $selected ? [
                ...$this->presenter->summary($selected->loadMissing('user:id,name')),
                'can_post' => $user->can('post', $selected),
            ] : null,
            'entries' => $entries->through(fn (ItineraryEntry $e) => $this->feed->present($e, $user, $memberIds)),
        ]);
    }
}
