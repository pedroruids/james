<?php

namespace App\Http\Controllers;

use App\Models\Itinerary;
use App\Models\Poi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Avaliações (1 a 5 estrelas) de POIs e de rotas. Avaliar outra vez substitui.
 */
class RatingController extends Controller
{
    public function ratePoi(Request $request, Poi $poi): RedirectResponse
    {
        Gate::authorize('rate', $poi);

        return $this->rate($request, $poi);
    }

    public function unratePoi(Request $request, Poi $poi): RedirectResponse
    {
        $poi->ratings()->where('user_id', $request->user()->id)->delete();

        return back();
    }

    public function rateItinerary(Request $request, Itinerary $itinerary): RedirectResponse
    {
        Gate::authorize('rate', $itinerary);

        return $this->rate($request, $itinerary);
    }

    public function unrateItinerary(Request $request, Itinerary $itinerary): RedirectResponse
    {
        $itinerary->ratings()->where('user_id', $request->user()->id)->delete();

        return back();
    }

    private function rate(Request $request, Poi|Itinerary $rateable): RedirectResponse
    {
        $data = $request->validate([
            'stars' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['stars' => 'estrelas', 'comment' => 'comentário']);

        $rating = $rateable->ratings()->firstOrNew(['user_id' => $request->user()->id]);
        $rating->forceFill([
            'user_id' => $request->user()->id,
            'stars' => (int) $data['stars'],
            'comment' => $data['comment'] ?? null,
        ])->save();

        return back();
    }
}
