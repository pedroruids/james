<?php

namespace App\Http\Controllers;

use App\Itineraries\FeedNotifier;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Track;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Carimbos (o "gosto" do james): carimbar ou tirar o carimbo de uma entrada
 * do feed, de um comentário, de uma rota ou de um trilho.
 */
class SealController extends Controller
{
    public function __construct(private readonly FeedNotifier $notifier) {}

    public function entry(Request $request, ItineraryEntry $entry): RedirectResponse
    {
        // Um trilho carregado carimba-se no próprio trilho.
        return $this->toggle($request, $entry->track_id ? $entry->track : $entry);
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

    /**
     * @param  ItineraryEntry|ItineraryEntryComment|Itinerary|Track  $sealable
     */
    private function toggle(Request $request, Model $sealable): RedirectResponse
    {
        Gate::authorize('seal', $sealable);

        $seal = $sealable->toggleSeal($request->user());

        if ($seal) {
            $this->notifier->sealed($seal->setRelation('sealable', $sealable)->setRelation('user', $request->user()));
        }

        return back();
    }
}
