<?php

namespace App\Http\Controllers;

use App\Itineraries\LegReshaper;
use App\Itineraries\RouteExtender;
use App\Itineraries\StopPlacer;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPlaces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tracks de uma rota: etapas (um por dia) e opcionais (variantes).
 */
class ItineraryLegController extends Controller
{
    public function store(Request $request, Itinerary $itinerary, TrackImporter $importer, TrackPlaces $places): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            'track_id' => ['required_without:file', 'nullable', 'integer'],
            'file' => ['required_without:track_id', 'nullable', 'file', 'max:'.config('james.max_upload_kb')],
            'kind' => ['required', Rule::in([ItineraryTrack::KIND_STAGE, ItineraryTrack::KIND_OPTIONAL])],
            'name' => ['nullable', 'string', 'max:200'],
            'alternative_to_id' => ['nullable', 'integer'],
        ], attributes: ['track_id' => 'track', 'file' => 'ficheiro']);

        if ($request->hasFile('file')) {
            try {
                $track = $importer->import($request->user(), $request->file('file'), [
                    'activity_type' => $itinerary->activity_type->value,
                    'visibility' => $itinerary->visibility->forTracks()->value,
                ]);
            } catch (TrackParseException $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
        } else {
            $track = Track::query()->visibleTo($request->user())->whereKey((int) $data['track_id'])->first()
                ?? throw ValidationException::withMessages(['track_id' => 'Esse trilho não existe ou é privado.']);
        }

        $leg = $itinerary->addLeg(
            $track,
            $data['kind'],
            $this->stageOf($itinerary, $data['alternative_to_id'] ?? null),
            $data['name'] ?? null,
        );
        $places->copyTo($itinerary, $track, $request->user(), $leg);

        return back();
    }

    public function update(Request $request, Itinerary $itinerary, ItineraryTrack $leg, StopPlacer $placer): RedirectResponse
    {
        Gate::authorize('update', $itinerary);
        abort_unless($leg->itinerary_id === $itinerary->id, 404);

        $data = $request->validate([
            'kind' => ['sometimes', Rule::in([ItineraryTrack::KIND_STAGE, ItineraryTrack::KIND_OPTIONAL])],
            'name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'alternative_to_id' => ['sometimes', 'nullable', 'integer'],
            'move' => ['sometimes', Rule::in(['up', 'down'])],
        ]);

        if (isset($data['move'])) {
            $itinerary->moveLeg($leg, $data['move'] === 'up' ? -1 : 1);

            return back();
        }

        if (array_key_exists('name', $data)) {
            $leg->name = $data['name'];
        }

        if (isset($data['kind'])) {
            $leg->kind = $data['kind'];
        }

        if ($leg->kind === ItineraryTrack::KIND_STAGE) {
            $leg->alternative_to_id = null;
            // Uma etapa deixa de poder ter variantes se passar a opcional, e vice-versa.
        } elseif (array_key_exists('alternative_to_id', $data)) {
            $leg->alternative_to_id = $this->stageOf($itinerary, $data['alternative_to_id'], $leg)?->id;
        }

        $leg->save();

        if ($leg->kind === ItineraryTrack::KIND_OPTIONAL) {
            // Variantes que apontavam para este track deixam de fazer sentido.
            $leg->alternatives()->update(['alternative_to_id' => null]);
        }

        $itinerary->renumber();

        if (isset($data['kind'])) {
            $placer->place($itinerary);
        }

        return back();
    }

    public function destroy(Itinerary $itinerary, ItineraryTrack $leg, RouteExtender $extender): RedirectResponse
    {
        Gate::authorize('update', $itinerary);
        abort_unless($leg->itinerary_id === $itinerary->id, 404);

        $extender->remove($itinerary, $leg);

        return back();
    }

    /**
     * Junta a etapa com a etapa seguinte num track só.
     */
    public function merge(Request $request, Itinerary $itinerary, ItineraryTrack $leg, LegReshaper $reshaper): RedirectResponse
    {
        Gate::authorize('update', $itinerary);
        abort_unless($leg->itinerary_id === $itinerary->id, 404);

        try {
            $reshaper->merge($request->user(), $itinerary, $leg);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['leg' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * Divide o track no ponto marcado no mapa.
     */
    public function split(Request $request, Itinerary $itinerary, ItineraryTrack $leg, LegReshaper $reshaper): RedirectResponse
    {
        Gate::authorize('update', $itinerary);
        abort_unless($leg->itinerary_id === $itinerary->id, 404);

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            $reshaper->split($request->user(), $itinerary, $leg, [(float) $data['lon'], (float) $data['lat']]);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['leg' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * A etapa (desta rota) da qual um opcional é alternativa.
     */
    private function stageOf(Itinerary $itinerary, ?int $id, ?ItineraryTrack $except = null): ?ItineraryTrack
    {
        if ($id === null) {
            return null;
        }

        $stage = $itinerary->legs()
            ->where('kind', ItineraryTrack::KIND_STAGE)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->find($id);

        return $stage ?? throw ValidationException::withMessages([
            'alternative_to_id' => 'Escolhe uma etapa desta rota.',
        ]);
    }
}
