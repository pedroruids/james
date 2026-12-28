<?php

namespace App\Http\Controllers;

use App\Itineraries\ItineraryPresenter;
use App\Itineraries\NextRoute;
use App\Itineraries\RoutesFeed;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Poi;
use App\Models\PoiClaim;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Início: a próxima rota e o que falta para ela, as novidades do feed e o que
 * a pessoa mexeu há pouco.
 */
class DashboardController extends Controller
{
    private const RECENT = 5;

    public function __construct(
        private readonly ItineraryPresenter $presenter,
        private readonly RoutesFeed $feed,
    ) {}

    public function __invoke(Request $request, NextRoute $next): Response
    {
        $user = $request->user();
        $source = $request->validate([
            'origem' => ['nullable', Rule::in(RoutesFeed::SOURCES)],
        ])['origem'] ?? null;

        return Inertia::render('dashboard', [
            'next' => fn () => $next->for($user),
            'source' => $source,
            'feed' => fn () => $this->feed($user, $source),
            'recent' => fn () => $this->recent($user),
            'moderation' => Gate::allows('moderate') ? [
                'pois' => Poi::query()->where('status', Poi::STATUS_PENDING)->count(),
                'claims' => PoiClaim::query()->where('status', PoiClaim::STATUS_PENDING)->count(),
            ] : null,
        ]);
    }

    /**
     * Últimas entradas do feed das rotas (pré-visualização; a página toda é /feed).
     *
     * @return list<array<string, mixed>>
     */
    private function feed(User $user, ?string $source): array
    {
        $memberIds = $this->feed->memberIds($user);

        return array_values($this->feed->entries($user, source: $source)
            ->limit(6)
            ->get()
            ->map(fn (ItineraryEntry $entry) => $this->feed->present($entry, $user, $memberIds))
            ->all());
    }

    /**
     * Os trilhos e as rotas da pessoa (e as partilhadas com ela), do mais recente.
     *
     * @return list<array<string, mixed>>
     */
    private function recent(User $user): array
    {
        $itineraries = Itinerary::query()
            ->withoutOfficial()
            ->where(fn (Builder $q) => $q
                ->where('itineraries.user_id', $user->id)
                ->orWhere(fn (Builder $shared) => $shared->sharedWith($user)))
            ->withTotals()
            ->with('user:id,name')
            ->latest('updated_at')
            ->limit(self::RECENT)
            ->get()
            ->toBase()
            ->map(fn (Itinerary $i) => [
                'kind' => 'itinerary',
                'at' => $i->updated_at,
                'itinerary' => $this->presenter->listItem($i),
            ]);

        $tracks = $user->tracks()
            ->latest('updated_at')
            ->limit(self::RECENT)
            ->get(['id', 'name', 'activity_type', 'distance_m', 'visibility', 'updated_at'])
            ->toBase()
            ->map(fn (Track $t) => [
                'kind' => 'track',
                'at' => $t->updated_at,
                'track' => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'activity_type' => $t->activity_type->value,
                    'distance_m' => $t->distance_m,
                    'visibility' => $t->visibility->value,
                ],
            ]);

        return array_values($itineraries->concat($tracks)
            ->sortByDesc('at')
            ->take(self::RECENT)
            ->map(fn (array $row) => Arr::except($row, 'at'))
            ->all());
    }
}
