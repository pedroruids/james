<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Poi;
use App\Support\Bbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PoiController extends Controller
{
    /**
     * GET /api/pois?bbox=oeste,sul,este,norte&category=albergue
     * Devolve uma FeatureCollection GeoJSON (até 1000 POIs aprovados).
     */
    public function index(Request $request): JsonResponse
    {
        $bbox = Bbox::fromQuery($request->query('bbox'))
            ?? throw ValidationException::withMessages(['bbox' => 'O parâmetro bbox é obrigatório.']);

        $pois = Poi::query()
            ->approved()
            ->inBbox($bbox)
            ->when($request->string('category')->isNotEmpty(), fn ($q) => $q->whereHas(
                'category', fn ($c) => $c->whereIn('slug', $request->string('category')->explode(',')),
            ))
            ->withCoordinates()
            ->with('category:id,slug,name,icon,group')
            ->limit(1000)
            ->get();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $pois->map(fn (Poi $poi) => [
                'type' => 'Feature',
                'id' => $poi->id,
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $poi->getAttribute('lon'), (float) $poi->getAttribute('lat')],
                ],
                'properties' => [
                    'name' => $poi->name,
                    'description' => $poi->description,
                    'category' => $poi->category->slug,
                    'category_name' => $poi->category->name,
                    'group' => $poi->category->group,
                    'icon' => $poi->category->icon,
                ],
            ])->all(),
        ]);
    }
}
