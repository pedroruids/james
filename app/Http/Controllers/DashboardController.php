<?php

namespace App\Http\Controllers;

use App\Enums\FeedVisibility;
use App\Enums\ItineraryVisibility;
use App\Itineraries\ItineraryPresenter;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryMember;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\PoiClaim;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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
    public function __construct(private readonly ItineraryPresenter $presenter) {}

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

    /** Entradas por origem no feed do dashboard. */
    private const FEED_LIMIT = 15;

    /**
     * Últimas entradas dos feeds: das rotas do utilizador, das partilhadas com
     * ele e das públicas (com feed aberto), cada uma marcada com a origem.
     *
     * @return list<array<string, mixed>>
     */
    private function feed(User $user): array
    {
        $memberOf = ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id);

        $sources = [
            'mine' => fn (Builder $q) => $q->where('user_id', $user->id),
            'shared' => fn (Builder $q) => $q->whereIn('id', $memberOf),
            'public' => fn (Builder $q) => $q
                ->where('visibility', ItineraryVisibility::Public->value)
                ->where('feed_visibility', FeedVisibility::Route->value)
                ->where('user_id', '!=', $user->id)
                ->whereNotIn('id', $memberOf),
        ];

        $items = [];
        foreach ($sources as $source => $filter) {
            $entries = ItineraryEntry::query()
                ->whereHas('itinerary', $filter)
                ->withCoordinates()
                ->with(['user:id,name', 'poi.category', 'leg', 'itinerary:id,slug,name,user_id,visibility,feed_visibility'])
                ->latest()
                ->latest('id')
                ->limit(self::FEED_LIMIT)
                ->get();

            foreach ($entries as $entry) {
                $items[] = [
                    ...$this->presenter->entry($entry, $this->legLabel($entry->leg), $user),
                    'source' => $source,
                    'itinerary' => ['slug' => $entry->itinerary->slug, 'name' => $entry->itinerary->name],
                ];
            }
        }

        // Mais recentes primeiro (datas ISO na mesma zona comparam como texto).
        usort($items, fn (array $a, array $b) => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);

        return $items;
    }

    private function legLabel(?ItineraryTrack $leg): ?string
    {
        if ($leg === null) {
            return null;
        }

        return $leg->kind === ItineraryTrack::KIND_STAGE ? 'Dia '.$leg->day : 'Variante';
    }
}
