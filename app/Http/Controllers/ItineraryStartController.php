<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartItineraryRequest;
use App\Itineraries\FeedActions;
use App\Models\Itinerary;
use Illuminate\Http\RedirectResponse;

/**
 * O dono ou um companheiro diz que começou a rota, e quando.
 */
class ItineraryStartController extends Controller
{
    public function store(StartItineraryRequest $request, Itinerary $itinerary, FeedActions $actions): RedirectResponse
    {
        $actions->start($request->user(), $itinerary, $request->startedAt());

        return back();
    }
}
