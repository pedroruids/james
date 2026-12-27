<?php

namespace App\Models;

use App\Enums\StopKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Um sítio que uma pessoa juntou a um trilho. Como em `ItineraryStop`, o nome
 * e o local são copiados do POI.
 *
 * @property int $id
 * @property int $track_id
 * @property int $user_id
 * @property int|null $poi_id
 * @property StopKind $kind
 * @property string $name
 */
#[Fillable(['track_id', 'user_id', 'poi_id', 'kind', 'name'])]
#[Hidden(['location'])]
class TrackPlace extends Model
{
    protected function casts(): array
    {
        return ['kind' => StopKind::class];
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<Poi, $this>
     */
    public function poi(): BelongsTo
    {
        return $this->belongsTo(Poi::class);
    }

    /**
     * @param  Builder<TrackPlace>  $query
     */
    public function scopeWithCoordinates(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('track_places.*');
        }

        $query->selectRaw('ST_Y(track_places.location) AS lat, ST_X(track_places.location) AS lon');
    }

    public function setLocation(float $lat, float $lon): static
    {
        // Só números formatados por nós: seguro para interpolar.
        // @phpstan-ignore argument.type
        $this->setAttribute('location', DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', $lon, $lat)));

        return $this;
    }
}
