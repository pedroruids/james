<?php

namespace App\Http\Controllers;

use App\Itineraries\ItineraryPresenter;
use App\Itineraries\RoutesFeed;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Poi;
use App\Models\PoiClaim;
use App\Models\Track;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página de quem entra: as suas rotas e trilhos, atalhos para criar, rotas
 * partilhadas consigo, o feed das rotas (suas, partilhadas e públicas), rotas
 * de outros para descobrir e, para admins, o que espera moderação.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly ItineraryPresenter $presenter,
        private readonly RoutesFeed $feed,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $myItineraries = $user->itineraries()
            ->withTotals()
            ->with('user:id,name')
            ->latest('updated_at')
            ->limit(4)
            ->get();

        $discover = Itinerary::query()
            ->visibleTo(null)
            ->withoutOfficial()
            ->where('user_id', '!=', $user->id)
            ->withTotals()
            ->with('user:id,name')
            ->latest()
            ->limit(3)
            ->get();

        $shared = Itinerary::query()
            ->sharedWith($user)
            ->withTotals()
            ->with('user:id,name')
            ->latest('updated_at')
            ->limit(4)
            ->get();

        $tracks = $user->tracks()
            ->latest()
            ->limit(5)
            ->get(['id', 'name', 'activity_type', 'distance_m', 'elevation_gain_m', 'created_at']);

        return Inertia::render('dashboard', [
            'stats' => [
                'tracks' => $user->tracks()->count(),
                'distance_m' => (float) $user->tracks()->sum('distance_m'),
                'elevation_gain_m' => (float) $user->tracks()->sum('elevation_gain_m'),
                'itineraries' => $user->itineraries()->count(),
                'pois' => Poi::query()->where('user_id', $user->id)->count(),
            ],
            'myItineraries' => $myItineraries->map(fn (Itinerary $i) => $this->presenter->listItem($i)),
            'shared' => $shared->map(fn (Itinerary $i) => $this->presenter->listItem($i)),
            'feed' => $this->feed($user),
            'discover' => $discover->map(fn (Itinerary $i) => $this->presenter->listItem($i)),
            'tracks' => $tracks->map(fn (Track $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'activity_label' => $t->activity_type->label(),
                'distance_m' => (float) $t->distance_m,
                'elevation_gain_m' => $t->elevation_gain_m === null ? null : (float) $t->elevation_gain_m,
                'created_at' => $t->created_at?->toIso8601String(),
            ]),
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
    private function feed(User $user): array
    {
        $memberIds = $this->feed->memberIds($user);

        return array_values($this->feed->entries($user)
            ->limit(6)
            ->get()
            ->map(fn (ItineraryEntry $entry) => $this->feed->present($entry, $user, $memberIds))
            ->all());
    }
}
