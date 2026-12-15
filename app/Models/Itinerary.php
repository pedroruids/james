<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rota planeada: um ou mais tracks (etapas de vários dias e/ou tracks
 * opcionais) e um feed de entradas (notas, POIs, fotos).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property ActivityType $activity_type
 * @property Visibility $visibility
 */
#[Fillable(['name', 'slug', 'description', 'activity_type', 'visibility'])]
class Itinerary extends Model
{
    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'visibility' => Visibility::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Todos os tracks da rota, pela ordem definida.
     *
     * @return HasMany<ItineraryTrack, $this>
     */
    public function legs(): HasMany
    {
        return $this->hasMany(ItineraryTrack::class)->orderBy('position');
    }

    /**
     * @return HasMany<ItineraryTrack, $this>
     */
    public function stages(): HasMany
    {
        return $this->legs()->where('kind', ItineraryTrack::KIND_STAGE);
    }

    /**
     * @return HasMany<ItineraryTrack, $this>
     */
    public function optionalTracks(): HasMany
    {
        return $this->legs()->where('kind', ItineraryTrack::KIND_OPTIONAL);
    }

    /**
     * @return HasMany<ItineraryEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ItineraryEntry::class)->latest();
    }
}
