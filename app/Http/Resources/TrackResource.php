<?php

namespace App\Http\Resources;

use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Track
 */
class TrackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'activity_type' => $this->activity_type->value,
            'activity_label' => $this->activity_type->label(),
            'visibility' => $this->visibility->value,
            'source_format' => $this->source_format,
            'points_count' => $this->points_count,
            'distance_m' => $this->distance_m,
            'elevation_gain_m' => $this->elevation_gain_m,
            'elevation_loss_m' => $this->elevation_loss_m,
            'min_elevation_m' => $this->min_elevation_m,
            'max_elevation_m' => $this->max_elevation_m,
            'duration_s' => $this->duration_s,
            'started_at' => $this->started_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'seals_count' => $this->when(
                $this->resource->getAttribute('seals_count') !== null,
                fn () => (int) $this->resource->getAttribute('seals_count'),
            ),
            // O dia da rota em que foi feito; só vai nas listas da própria pessoa.
            'made_for' => $this->whenLoaded('recording', fn () => $this->recording === null ? null : [
                'slug' => $this->recording->itinerary->slug,
                'name' => $this->recording->itinerary->name,
                'day' => $this->recording->leg?->day,
            ]),
            'bbox' => $this->bbox(),
            'geometry' => $this->when(
                $this->resource->getAttribute('geojson') !== null,
                fn () => $this->geoJsonGeometry(),
            ),
        ];
    }
}
