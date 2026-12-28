<?php

namespace App\Tracks;

use App\Models\Track;
use Illuminate\Database\Eloquent\Builder;

/**
 * Onde começa cada trilho, para os ícones do mapa.
 */
final class TrackStarts
{
    /**
     * @param  Builder<Track>  $query
     * @return list<array{id: int, name: string, distance_m: float, activity_type: string, lon: float, lat: float}>
     */
    public static function of(Builder $query): array
    {
        return array_values($query
            ->select(['id', 'name', 'activity_type', 'distance_m'])
            ->selectRaw('ST_X(ST_StartPoint(geom)) AS start_lon, ST_Y(ST_StartPoint(geom)) AS start_lat')
            ->orderBy('name')
            ->get()
            ->map(fn (Track $track) => [
                'id' => $track->id,
                'name' => $track->name,
                'distance_m' => round($track->distance_m),
                'activity_type' => $track->activity_type->value,
                'lon' => round((float) $track->getAttribute('start_lon'), 5),
                'lat' => round((float) $track->getAttribute('start_lat'), 5),
            ])
            ->all());
    }
}
