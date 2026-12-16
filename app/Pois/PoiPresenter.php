<?php

namespace App\Pois;

use App\Models\Poi;

/**
 * Formato dos POIs para as páginas, o mapa (GeoJSON) e a API.
 */
class PoiPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function feature(Poi $poi): array
    {
        return [
            'type' => 'Feature',
            'id' => $poi->id,
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [(float) $poi->getAttribute('lon'), (float) $poi->getAttribute('lat')],
            ],
            'properties' => [
                'id' => $poi->id,
                'name' => $poi->name,
                'description' => $poi->description,
                'category' => $poi->category->slug,
                'category_name' => $poi->category->name,
                'group' => $poi->category->group,
                'icon' => $poi->category->icon,
                'status' => $poi->status,
                'stamps' => $poi->stamps,
            ],
        ];
    }

    /**
     * Precisa de withCoordinates() e das relações category e user.
     *
     * @return array<string, mixed>
     */
    public function detail(Poi $poi): array
    {
        return [
            'id' => $poi->id,
            'name' => $poi->name,
            'description' => $poi->description,
            'address' => $poi->address,
            'website' => $poi->website,
            'phone' => $poi->phone,
            'opening_hours' => $poi->opening_hours,
            'stamps' => $poi->stamps,
            'managed' => $poi->owner_id !== null,
            'elevation_m' => $poi->elevation_m,
            'lat' => (float) $poi->getAttribute('lat'),
            'lon' => (float) $poi->getAttribute('lon'),
            'category' => [
                'id' => $poi->category->id,
                'slug' => $poi->category->slug,
                'name' => $poi->category->name,
                'group' => $poi->category->group,
            ],
            'source' => $poi->source,
            'status' => $poi->status,
            'review_note' => $poi->review_note,
            'user' => $poi->user ? ['id' => $poi->user->id, 'name' => $poi->user->name] : null,
            'created_at' => $poi->created_at?->toIso8601String(),
        ];
    }
}
