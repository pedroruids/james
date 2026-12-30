<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Weather\RainAhead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeatherController extends Controller
{
    /**
     * POST /api/weather/rain {points: [{lat, lon, in_min}]}: a chuva que se vai apanhar, com os
     * sítios por onde se conta passar e daqui a quantos minutos. As posições não ficam guardadas.
     */
    public function rain(Request $request, RainAhead $rain): JsonResponse
    {
        $data = $request->validate([
            'points' => ['required', 'array', 'min:1', 'max:6'],
            'points.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'points.*.lon' => ['required', 'numeric', 'between:-180,180'],
            'points.*.in_min' => ['required', 'integer', 'between:0,'.RainAhead::MINUTES],
        ]);

        return response()->json(['data' => $rain->for(array_map(fn (array $p) => [
            'lat' => (float) $p['lat'], 'lon' => (float) $p['lon'], 'in_min' => (int) $p['in_min'],
        ], array_values($data['points'])))]);
    }
}
