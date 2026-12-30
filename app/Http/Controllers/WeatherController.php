<?php

namespace App\Http\Controllers;

use App\Enums\TravelMode;
use App\Itineraries\ShareLinkAccess;
use App\Models\Itinerary;
use App\Models\Track;
use App\Weather\DayForecast;
use App\Weather\Passage;
use App\Weather\RouteWeather;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * O tempo num trilho ou nos dias de uma rota.
 */
class WeatherController extends Controller
{
    /**
     * GET tracks/{id}/tempo?dia=AAAA-MM-DD&hora=8
     */
    public function track(Request $request, int $track, DayForecast $forecast): JsonResponse
    {
        $model = Track::query()->withGeoJson(Passage::TOLERANCE)->findOrFail($track);
        Gate::authorize('view', $model);

        $data = $request->validate([
            'dia' => ['required', 'date_format:Y-m-d'],
            'hora' => ['nullable', 'integer', 'between:0,23'],
        ]);

        return response()->json($forecast->for(
            $model,
            $model->activity_type->travelMode() ?? TravelMode::Foot,
            $data['dia'],
            (int) ($data['hora'] ?? DayForecast::HOUR),
            canReverse: true,
        ));
    }

    /**
     * GET rotas/{slug}/tempo: um por dia; vazio se a rota não tiver data de partida.
     */
    public function itinerary(Request $request, Itinerary $itinerary, RouteWeather $weather, ShareLinkAccess $links): JsonResponse
    {
        $links->grantFromRequest($itinerary);
        Gate::authorize('view', $itinerary);

        return response()->json(['days' => $weather->for($itinerary, $request->user())]);
    }
}
