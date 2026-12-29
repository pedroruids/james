<?php

namespace App\Http\Controllers;

use App\Http\Requests\EndItineraryRequest;
use App\Itineraries\FeedActions;
use App\Models\Itinerary;
use Illuminate\Http\RedirectResponse;

/**
 * O dono ou um companheiro diz que terminou a rota, no último dia ou antes.
 */
class ItineraryEndController extends Controller
{
    public function store(EndItineraryRequest $request, Itinerary $itinerary, FeedActions $actions): RedirectResponse
    {
        $actions->end($request->user(), $itinerary, $request->endedAt(), $request->validated('reason'));

        return back();
    }
}
