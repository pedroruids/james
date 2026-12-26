<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um track dentro de uma rota: etapa (stage) ou opcional (optional).
 * Um opcional pode indicar a etapa da qual é alternativa.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property int $track_id
 * @property string $kind
 * @property int $position
 * @property int|null $day
 * @property string|null $name
 * @property int|null $alternative_to_id
 */
#[Fillable(['track_id', 'kind', 'position', 'day', 'name', 'alternative_to_id'])]
class ItineraryTrack extends Model
{
    public const KIND_STAGE = 'stage';

    public const KIND_OPTIONAL = 'optional';

    /**
     * @return BelongsTo<Itinerary, $this>
     */
    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<ItineraryTrack, $this>
     */
    public function alternativeTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'alternative_to_id');
    }

    /**
     * @return HasMany<ItineraryTrack, $this>
     */
    public function alternatives(): HasMany
    {
        return $this->hasMany(self::class, 'alternative_to_id');
    }

    /**
     * @return HasMany<ItineraryEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ItineraryEntry::class);
    }

    /**
     * @return HasMany<ItineraryStop, $this>
     */
    public function stops(): HasMany
    {
        return $this->hasMany(ItineraryStop::class);
    }

    public function isOptional(): bool
    {
        return $this->kind === self::KIND_OPTIONAL;
    }
}
