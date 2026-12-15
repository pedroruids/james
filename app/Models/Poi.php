<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Ponto de interesse: dormir, comer, água, monumentos, oficinas...
 * Carregado pela equipa (source=admin) ou pela comunidade (source=community,
 * fica pending até ser aprovado).
 *
 * @property int $id
 * @property int $poi_category_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $description
 * @property string $source
 * @property string $status
 */
#[Fillable(['poi_category_id', 'name', 'description', 'elevation_m', 'address', 'website', 'phone'])]
#[Hidden(['location'])]
class Poi extends Model
{
    /**
     * @return BelongsTo<PoiCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PoiCategory::class, 'poi_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<Poi>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', 'approved');
    }

    /**
     * @param  Builder<Poi>  $query
     * @param  array{0: float, 1: float, 2: float, 3: float}  $bbox
     */
    public function scopeInBbox(Builder $query, array $bbox): void
    {
        $query->whereRaw('location && ST_MakeEnvelope(?, ?, ?, ?, 4326)', $bbox);
    }

    /**
     * @param  Builder<Poi>  $query
     */
    public function scopeWithCoordinates(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('pois.*');
        }

        $query->addSelect(DB::raw('ST_Y(location) AS lat'), DB::raw('ST_X(location) AS lon'));
    }

    public function setLocation(float $lat, float $lon): static
    {
        // Só números formatados por nós: seguro para interpolar.
        // @phpstan-ignore argument.type
        $this->setAttribute('location', DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', $lon, $lat)));

        return $this;
    }
}
