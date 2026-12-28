<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEntryRequest;
use App\Itineraries\FeedActions;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Feed de uma rota: notas, POIs e fotos, opcionalmente num track e num ponto do mapa.
 */
class ItineraryEntryController extends Controller
{
    public function store(StoreEntryRequest $request, Itinerary $itinerary, FeedActions $actions): RedirectResponse
    {
        $actions->post($request->user(), $itinerary, $request->validated(), $request->file('photo'));

        return back();
    }

    public function destroy(ItineraryEntry $entry): RedirectResponse
    {
        Gate::authorize('delete', $entry);

        if ($entry->photo_path && $entry->photo_disk) {
            Storage::disk($entry->photo_disk)->delete($entry->photo_path);
        }

        $entry->delete();

        return back();
    }

    public function photo(ItineraryEntry $entry): StreamedResponse
    {
        Gate::authorize('view', $entry);
        abort_unless($entry->photo_path && $entry->photo_disk, 404);

        return Storage::disk($entry->photo_disk)->response($entry->photo_path);
    }
}
