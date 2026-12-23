<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracks\StoreTrackRequest;
use App\Http\Resources\TrackResource;
use App\Models\ItineraryEntry;
use App\Models\Track;
use App\Support\Bbox;
use App\Support\Search;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TrackController extends Controller
{
    /**
     * GET /api/tracks?bbox=oeste,sul,este,norte&activity=mtb,gravel&q=texto&mine=1&sort=recent|shortest|longest
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bbox = Bbox::fromQuery($request->query('bbox'));

        $tracks = Track::query()
            ->visibleTo($request->user())
            ->when($bbox, fn ($q) => $q->inBbox($bbox))
            ->when($request->string('activity')->isNotEmpty(), fn ($q) => $q
                ->whereIn('activity_type', $request->string('activity')->explode(',')->all()))
            ->when($request->string('q')->trim()->isNotEmpty(), fn ($q) => $q
                ->where('name', 'ilike', Search::contains($request->string('q')->toString())))
            ->when($request->boolean('mine'), fn ($q) => $q->where('user_id', $request->user()->id ?? 0))
            ->withGeoJson(0.0001)
            ->with('user:id,name')
            ->withCount('seals')
            ->when(
                in_array($request->query('sort'), ['shortest', 'longest'], true),
                fn ($q) => $q->orderBy('distance_m', $request->query('sort') === 'longest' ? 'desc' : 'asc')->orderBy('id'),
                fn ($q) => $q->latest()->latest('id'),
            )
            ->paginate(min((int) $request->query('per_page', 50), 200));

        return TrackResource::collection($tracks);
    }

    /**
     * GET /api/tracks/{id}: trilho com a geometria completa (lon, lat, altitude).
     */
    public function show(Request $request, int $track): TrackResource
    {
        $model = Track::query()->withGeoJson()->with('user:id,name')->findOrFail($track);

        Gate::forUser($request->user())->authorize('view', $model);

        return (new TrackResource($model))->additional(['meta' => [
            'seals' => $model->sealSummary($request->user(), withNames: true),
            'can_seal' => $request->user()?->can('seal', $model) ?? false,
        ]]);
    }

    /**
     * POST /api/tracks: gravação da app (GPX). Com `client_ref` (uuid), reenviar a
     * mesma gravação depois de uma falha de rede devolve o trilho já guardado.
     */
    public function store(StoreTrackRequest $request, TrackImporter $importer): JsonResponse
    {
        $user = $request->user();
        $ref = $request->validate(['client_ref' => ['nullable', 'uuid']])['client_ref'] ?? null;

        $existing = $ref ? $user->tracks()->where('client_ref', $ref)->first() : null;
        if ($existing) {
            return response()->json(['data' => ['id' => $existing->id]]);
        }

        try {
            $track = DB::transaction(function () use ($request, $importer, $user, $ref) {
                $track = $importer->import($user, $request->file('file'), $request->safe()->except('file'));
                $track->forceFill(['client_ref' => $ref])->save();
                ItineraryEntry::forTrack($track);

                return $track;
            });
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return response()->json(['data' => ['id' => $track->id]], 201);
    }
}
