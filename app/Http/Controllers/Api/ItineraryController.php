<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StartItineraryRequest;
use App\Itineraries\FeedActions;
use App\Itineraries\ItineraryPresenter;
use App\Models\Itinerary;
use App\Models\ItineraryMember;
use App\Support\Search;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ItineraryController extends Controller
{
    /**
     * GET /api/itineraries?q=texto&mine=1: rotas visíveis; `mine` são as minhas e as partilhadas comigo.
     */
    public function index(Request $request, ItineraryPresenter $presenter): JsonResponse
    {
        $user = $request->user();

        $page = Itinerary::query()
            ->visibleTo($user)
            ->when($request->boolean('mine'), fn ($q) => $user
                ? $q->where(fn ($q) => $q
                    ->where('itineraries.user_id', $user->id)
                    ->orWhereIn('itineraries.id', ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id)))
                : $q->whereRaw('false'))
            ->when($request->string('q')->trim()->isNotEmpty(), fn ($q) => $q
                ->where('itineraries.name', 'ilike', Search::contains($request->string('q')->toString())))
            ->with('user:id,name')
            ->withTotals()
            ->withCount('seals')
            ->latest()
            ->latest('id')
            ->simplePaginate(24);

        return response()->json([
            'data' => array_map(fn (Itinerary $i) => $presenter->listItem($i), $page->items()),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /**
     * GET /api/itineraries/{slug}: rota com tracks (geometria), totais, feed e POIs à volta.
     */
    public function show(Request $request, Itinerary $itinerary, ItineraryPresenter $presenter): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $itinerary);

        $user = $request->user();

        $data = $presenter->full($itinerary, $user);

        return response()->json([
            'data' => [...$data, 'entries' => array_map(ItineraryPresenter::forApp(...), $data['entries'])],
            'meta' => [
                'seals' => $itinerary->sealSummary($user, withNames: true),
                'can_seal' => $user?->can('seal', $itinerary) ?? false,
                'can_post' => $user?->can('post', $itinerary) ?? false,
                'can_start' => $user?->can('start', $itinerary) ?? false,
                // Quem faz a rota e quando começou; null para quem não foi convidado.
                'crew' => $presenter->crew($itinerary, $user),
            ],
        ]);
    }

    /**
     * POST /api/itineraries/{slug}/start: comecei a rota, agora ou em `started_at` (ISO 8601).
     * Repetir acerta a hora. Devolve quem faz a rota.
     */
    public function start(StartItineraryRequest $request, Itinerary $itinerary, FeedActions $actions, ItineraryPresenter $presenter): JsonResponse
    {
        $actions->start($request->user(), $itinerary, $request->startedAt());

        return response()->json(['data' => $presenter->crew($itinerary, $request->user())]);
    }

    /**
     * DELETE /api/itineraries/{slug}/start: afinal não comecei.
     */
    public function undoStart(Request $request, Itinerary $itinerary, ItineraryPresenter $presenter): JsonResponse
    {
        Gate::authorize('start', $itinerary);

        $itinerary->startOf($request->user())?->delete();

        return response()->json(['data' => $presenter->crew($itinerary, $request->user())]);
    }
}
