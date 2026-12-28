<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Pois\PoiPresenter;
use App\Support\Bbox;
use App\Support\Search;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PoiController extends Controller
{
    /**
     * GET /api/pois?bbox=oeste,sul,este,norte&category=albergue ou /api/pois?q=nome
     * (category=carimbo inclui todos os sítios que carimbam a credencial).
     * Devolve uma FeatureCollection GeoJSON (até 1000 POIs aprovados).
     */
    public function index(Request $request, PoiPresenter $presenter): JsonResponse
    {
        $bbox = Bbox::fromQuery($request->query('bbox'));
        $search = $request->string('q')->trim()->toString();

        if ($bbox === null && mb_strlen($search) < 2) {
            throw ValidationException::withMessages(['bbox' => 'O parâmetro bbox é obrigatório.']);
        }

        $pois = Poi::query()
            ->approved()
            ->when($bbox, fn ($q) => $q->inBbox($bbox))
            ->when($search !== '', fn ($q) => $q->where('pois.name', 'ilike', Search::contains($search))->orderBy('pois.name'))
            ->when($request->string('category')->isNotEmpty(), function ($q) use ($request) {
                $slugs = $request->string('category')->explode(',')->all();
                $q->where(function ($q) use ($slugs) {
                    $q->whereHas('category', fn ($c) => $c->whereIn('slug', $slugs));
                    // "carimbo" também apanha os sítios de outras categorias que carimbam.
                    if (in_array('carimbo', $slugs, true)) {
                        $q->orWhere('stamps', true);
                    }
                });
            })
            ->withCoordinates()
            ->with('category:id,slug,name,icon,group')
            // Procurar por nome, sem dizer onde, dá uma lista curta.
            ->limit($bbox ? 1000 : 50)
            ->get();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $pois->map(fn (Poi $poi) => $presenter->feature($poi))->all(),
        ]);
    }

    /**
     * GET /api/pois/categories: para propor um sítio novo.
     */
    public function categories(): JsonResponse
    {
        return response()->json(['data' => PoiCategory::query()->orderBy('id')->get(['id', 'slug', 'name', 'group'])]);
    }

    /**
     * GET /api/pois/{id}: ficha de um POI, com avaliações.
     */
    public function show(Request $request, int $poi, PoiPresenter $presenter): JsonResponse
    {
        $model = Poi::query()->withCoordinates()->with(['category', 'user:id,name'])->findOrFail($poi);
        Gate::authorize('view', $model);

        return response()->json(['data' => [
            ...$presenter->detail($model),
            'ratings' => $model->ratingSummary($request->user()),
        ]]);
    }
}
