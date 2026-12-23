<?php

namespace App\Http\Controllers;

use App\Itineraries\FeedActions;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Track;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Carimbos (o "gosto" do james): carimbar ou tirar o carimbo de uma entrada
 * do feed, de um comentário, de uma rota ou de um trilho.
 */
class SealController extends Controller
{
    public function __construct(private readonly FeedActions $actions) {}

    public function entry(Request $request, ItineraryEntry $entry): RedirectResponse
    {
        return $this->toggle($request, $entry);
    }

    public function comment(Request $request, ItineraryEntryComment $comment): RedirectResponse
    {
        return $this->toggle($request, $comment);
    }

    public function itinerary(Request $request, Itinerary $itinerary): RedirectResponse
    {
        return $this->toggle($request, $itinerary);
    }

    public function track(Request $request, Track $track): RedirectResponse
    {
        return $this->toggle($request, $track);
    }

    private function toggle(Request $request, ItineraryEntry|ItineraryEntryComment|Itinerary|Track $sealable): RedirectResponse
    {
        $this->actions->toggleSeal($request->user(), $sealable);

        return back();
    }
}
