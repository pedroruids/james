<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Itineraries\NextRoute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * GET /api/home: a rota que está a decorrer, com o dia de hoje, ou a próxima; null sem rotas.
     */
    public function __invoke(Request $request, NextRoute $next): JsonResponse
    {
        return response()->json(['data' => $next->for($request->user())]);
    }
}
