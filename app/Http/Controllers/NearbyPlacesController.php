<?php

namespace App\Http\Controllers;

use App\Models\Itinerary;
use App\Models\Track;
use App\Pois\NearbyPlaces;
use App\Pois\TrackSurroundings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * O que há perto de um trilho ou de um dia de uma rota, para juntar à lista.
 * Os que faltam no james vêm do OpenStreetMap, a pedido.
 */
class NearbyPlacesController extends Controller
{
    public function __construct(
        private readonly NearbyPlaces $places,
        private readonly TrackSurroundings $surroundings,
    ) {}

    public function track(Request $request, Track $track): JsonResponse
    {
        Gate::authorize('view', $track);

        return $this->answer($request, $track);
    }

    public function searchTrack(Request $request, Track $track): JsonResponse
    {
        Gate::authorize('view', $track);

        return $this->search($request, $track);
    }

    public function leg(Request $request, Itinerary $itinerary, int $leg): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        return $this->answer($request, $this->trackOf($itinerary, $leg), $itinerary);
    }

    public function searchLeg(Request $request, Itinerary $itinerary, int $leg): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        return $this->search($request, $this->trackOf($itinerary, $leg), $itinerary);
    }

    private function trackOf(Itinerary $itinerary, int $leg): Track
    {
        return Track::query()->findOrFail($itinerary->legs()->whereKey($leg)->firstOrFail()->track_id);
    }

    private function search(Request $request, Track $track, ?Itinerary $itinerary = null): JsonResponse
    {
        if (! $this->surroundings->isFresh($track)) {
            try {
                $this->surroundings->search($track);
            } catch (RuntimeException $e) {
                Log::warning('POIs à volta do trilho: '.$e->getMessage(), ['track' => $track->id]);
                abort(503, 'O OpenStreetMap não respondeu.');
            }
        }

        return $this->answer($request, $track, $itinerary);
    }

    /** `complete` diz se já se procurou no OpenStreetMap (ou se não vale a pena tentar). */
    private function answer(Request $request, Track $track, ?Itinerary $itinerary = null): JsonResponse
    {
        return response()->json([
            'places' => $this->places->along($track->id, $request->user(), $itinerary?->source_itinerary_id),
            'complete' => $this->surroundings->isFresh($track) || ! $this->surroundings->canSearch($track),
        ]);
    }
}
