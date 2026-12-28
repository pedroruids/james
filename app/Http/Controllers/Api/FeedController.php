<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEntryRequest;
use App\Itineraries\FeedActions;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\RoutesFeed;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Track;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Feed na app móvel: publicações, comentários e carimbos.
 */
class FeedController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly RoutesFeed $feed,
        private readonly FeedActions $actions,
    ) {}

    /**
     * GET /api/feed?source=mine|shared|public&itinerary={slug}
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $filters = $request->validate([
            'source' => ['nullable', Rule::in(RoutesFeed::SOURCES)],
            'itinerary' => ['nullable', 'string'],
        ]);

        $selected = null;
        if (! empty($filters['itinerary'])) {
            $selected = Itinerary::query()->where('slug', $filters['itinerary'])->firstOrFail();
            Gate::authorize('viewFeed', $selected);
        }

        $memberIds = $this->feed->memberIds($user);
        $entries = $this->feed->entries($user, $selected, $filters['source'] ?? null)->simplePaginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(
                fn (ItineraryEntry $e) => ItineraryPresenter::forApp($this->feed->present($e, $user, $memberIds)),
                $entries->items(),
            ),
            'next_page' => $entries->hasMorePages() ? $entries->currentPage() + 1 : null,
        ]);
    }

    /**
     * POST /api/itineraries/{slug}/entries: publicar uma nota, uma foto ou um sítio.
     */
    public function store(StoreEntryRequest $request, Itinerary $itinerary): JsonResponse
    {
        $entry = $this->actions->post($request->user(), $itinerary, $request->validated(), $request->file('photo'));

        return response()->json(['data' => ['id' => $entry->id]], $entry->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * GET /api/entries/{id}: uma publicação, com comentários e quem a carimbou.
     */
    public function show(Request $request, ItineraryEntry $entry): JsonResponse
    {
        Gate::authorize('view', $entry);

        $user = $request->user();
        $full = $this->feed->entries($user, $entry->itinerary)->whereKey($entry->id)->firstOrFail();

        return response()->json(['data' => [
            ...ItineraryPresenter::forApp($this->feed->present($full, $user, $this->feed->memberIds($user))),
            'seals' => ($full->track ?? $full)->sealSummary($user, withNames: true),
        ]]);
    }

    /**
     * POST /api/entries/{id}/comments
     */
    public function comment(Request $request, ItineraryEntry $entry): JsonResponse
    {
        Gate::authorize('interact', $entry);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], attributes: ['body' => 'comentário']);
        $comment = $this->actions->comment($request->user(), $entry, $data['body']);

        return response()->json(['data' => ['id' => $comment->id]], 201);
    }

    /**
     * DELETE /api/comments/{id}
     */
    public function destroyComment(ItineraryEntryComment $comment): Response
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return response()->noContent();
    }

    public function sealEntry(Request $request, ItineraryEntry $entry): JsonResponse
    {
        return $this->seal($request, $entry);
    }

    public function sealComment(Request $request, ItineraryEntryComment $comment): JsonResponse
    {
        return $this->seal($request, $comment);
    }

    public function sealItinerary(Request $request, Itinerary $itinerary): JsonResponse
    {
        return $this->seal($request, $itinerary);
    }

    public function sealTrack(Request $request, Track $track): JsonResponse
    {
        return $this->seal($request, $track);
    }

    /**
     * Carimba ou tira o carimbo e devolve o novo total.
     */
    private function seal(Request $request, ItineraryEntry|ItineraryEntryComment|Itinerary|Track $sealable): JsonResponse
    {
        $user = $request->user();
        $sealed = $this->actions->toggleSeal($user, $sealable);

        return response()->json(['data' => $sealed->sealSummary($user, withNames: true)]);
    }
}
