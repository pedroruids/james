<?php

namespace App\Http\Controllers;

use App\Itineraries\FeedNotifier;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Poi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Feed de uma rota: notas, POIs e fotos, opcionalmente num track e num ponto do mapa.
 */
class ItineraryEntryController extends Controller
{
    public function store(Request $request, Itinerary $itinerary, FeedNotifier $notifier): RedirectResponse
    {
        Gate::authorize('post', $itinerary);

        $data = $request->validate([
            'type' => ['required', Rule::in([ItineraryEntry::TYPE_NOTE, ItineraryEntry::TYPE_POI, ItineraryEntry::TYPE_PHOTO])],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
            'itinerary_track_id' => [
                'nullable', 'integer',
                Rule::exists('itinerary_tracks', 'id')->where('itinerary_id', $itinerary->id),
            ],
            'lat' => ['nullable', 'required_with:lon', 'required_if:type,poi', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'required_with:lat', 'required_if:type,poi', 'numeric', 'between:-180,180'],
            'poi_category_id' => ['nullable', 'required_if:type,poi', 'exists:poi_categories,id'],
            'photo' => ['nullable', 'required_if:type,photo', 'image', 'max:10240'],
        ], [
            'lat.required_if' => 'Marca o sítio no mapa.',
            'lon.required_if' => 'Marca o sítio no mapa.',
        ], [
            'title' => 'título',
            'poi_category_id' => 'categoria',
            'photo' => 'foto',
        ]);

        $entry = DB::transaction(function () use ($request, $itinerary, $data) {
            $entry = new ItineraryEntry([
                'type' => $data['type'],
                'title' => $data['title'],
                'body' => $data['body'] ?? null,
                'itinerary_track_id' => $data['itinerary_track_id'] ?? null,
            ]);
            $entry->itinerary_id = $itinerary->id;
            $entry->user_id = $request->user()->id;

            if (isset($data['lat'], $data['lon'])) {
                $entry->setLocation((float) $data['lat'], (float) $data['lon']);
            }

            if ($data['type'] === ItineraryEntry::TYPE_POI) {
                // Proposta da comunidade: fica pendente até ser aprovada.
                $poi = new Poi([
                    'poi_category_id' => $data['poi_category_id'],
                    'name' => $data['title'],
                    'description' => $data['body'] ?? null,
                ]);
                $poi->forceFill(['user_id' => $request->user()->id, 'source' => 'community', 'status' => 'pending'])
                    ->setLocation((float) $data['lat'], (float) $data['lon'])
                    ->save();
                $entry->poi_id = $poi->id;
            }

            if ($data['type'] === ItineraryEntry::TYPE_PHOTO) {
                $disk = config('james.photos_disk');
                $entry->photo_disk = $disk;
                $path = $request->file('photo')->store('itineraries/'.$itinerary->id, $disk);

                if ($path === false) {
                    throw ValidationException::withMessages(['photo' => 'Não foi possível guardar a foto.']);
                }

                $entry->photo_path = $path;
            }

            $entry->save();

            return $entry;
        });

        $notifier->entryPosted($entry);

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
