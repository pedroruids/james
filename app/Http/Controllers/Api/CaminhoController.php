<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Itineraries\CaminhoPresenter;
use App\Models\Caminho;
use Illuminate\Http\JsonResponse;

class CaminhoController extends Controller
{
    /**
     * GET /api/caminhos: os Caminhos de Santiago e as Grandes Rotas (`kind`). `modes[].plan` é o slug da rota com as etapas.
     */
    public function index(CaminhoPresenter $presenter): JsonResponse
    {
        return response()->json([
            'data' => Caminho::query()->has('plans')->orderBy('position')->get()
                ->map(fn (Caminho $c) => ['id' => $c->id, ...$presenter->summary($c)]),
        ]);
    }
}
