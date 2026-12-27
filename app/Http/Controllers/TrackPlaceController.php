<?php

namespace App\Http\Controllers;

use App\Enums\StopKind;
use App\Models\Poi;
use App\Models\Track;
use App\Models\TrackPlace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Os sítios que a pessoa junta a um trilho que pode ver, mesmo que não seja dela.
 */
class TrackPlaceController extends Controller
{
    private const MAX_PLACES = 200;

    public function store(Request $request, Track $track): RedirectResponse
    {
        Gate::authorize('view', $track);

        $data = $request->validate([
            'kind' => ['required', Rule::enum(StopKind::class)],
            'poi_id' => ['nullable', 'integer'],
            'name' => ['required_without:poi_id', 'nullable', 'string', 'max:200'],
            'lat' => ['required_without:poi_id', 'nullable', 'numeric', 'between:-90,90'],
            'lon' => ['required_without:poi_id', 'nullable', 'numeric', 'between:-180,180'],
        ], [
            'lat.required_without' => 'Marca o local no mapa.',
            'lon.required_without' => 'Marca o local no mapa.',
        ], ['name' => 'nome']);

        $user = $request->user();
        $mine = TrackPlace::query()->where('track_id', $track->id)->where('user_id', $user->id);

        if ((clone $mine)->count() >= self::MAX_PLACES) {
            throw ValidationException::withMessages(['name' => 'Um trilho leva '.self::MAX_PLACES.' sítios, no máximo.']);
        }

        $place = new TrackPlace(['track_id' => $track->id, 'user_id' => $user->id, 'kind' => $data['kind']]);

        if (isset($data['poi_id'])) {
            $poi = Poi::query()->visibleTo($user)->withCoordinates()->whereKey((int) $data['poi_id'])->first()
                ?? throw ValidationException::withMessages(['poi_id' => 'Esse sítio já não existe.']);

            if ((clone $mine)->where('poi_id', $poi->id)->exists()) {
                return back();
            }

            $place->fill(['poi_id' => $poi->id, 'name' => $poi->name]);
            $place->setLocation((float) $poi->getAttribute('lat'), (float) $poi->getAttribute('lon'));
        } else {
            $place->name = $data['name'];
            $place->setLocation((float) $data['lat'], (float) $data['lon']);
        }

        $place->save();

        return back();
    }

    public function destroy(Request $request, Track $track, TrackPlace $place): RedirectResponse
    {
        abort_unless($place->track_id === $track->id && $place->user_id === $request->user()->id, 404);

        $place->delete();

        return back();
    }
}
