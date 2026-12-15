<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrackResource;
use App\Models\Track;
use App\Support\Bbox;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TrackController extends Controller
{
    /**
     * GET /api/tracks?bbox=oeste,sul,este,norte&activity=mtb
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bbox = Bbox::fromQuery($request->query('bbox'));

        $tracks = Track::query()
            ->visibleTo($request->user())
            ->when($bbox, fn ($q) => $q->inBbox($bbox))
            ->when($request->query('activity'), fn ($q, $type) => $q->where('activity_type', $type))
            ->withGeoJson(0.0001)
            ->latest()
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

        return new TrackResource($model);
    }
}
