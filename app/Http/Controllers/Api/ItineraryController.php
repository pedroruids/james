<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Itineraries\ItineraryPresenter;
use App\Models\Itinerary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ItineraryController extends Controller
{
    /**
     * GET /api/itineraries/{slug}: rota com tracks (geometria), totais, feed e POIs à volta.
     */
    public function show(Request $request, Itinerary $itinerary, ItineraryPresenter $presenter): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $itinerary);

        return response()->json(['data' => $presenter->full($itinerary, $request->user())]);
    }
}
