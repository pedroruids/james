<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Entrada do feed de uma rota: nota, POI ou foto, opcionalmente com local.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property int $user_id
 * @property string $type
 * @property int|null $itinerary_track_id
 * @property string|null $title
 * @property string|null $body
 * @property int|null $poi_id
 * @property string|null $photo_disk
 * @property string|null $photo_path
 */
#[Fillable(['type', 'title', 'body', 'poi_id', 'itinerary_track_id'])]
#[Hidden(['location', 'photo_disk', 'photo_path'])]
class ItineraryEntry extends Model
{
    public const TYPE_NOTE = 'note';

    public const TYPE_POI = 'poi';

    public const TYPE_PHOTO = 'photo';

    /**
     * @return BelongsTo<Itinerary, $this>
     */
    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Poi, $this>
     */
    public function poi(): BelongsTo
    {
        return $this->belongsTo(Poi::class);
    }

    /**
     * @return BelongsTo<ItineraryTrack, $this>
     */
    public function leg(): BelongsTo
    {
        return $this->belongsTo(ItineraryTrack::class, 'itinerary_track_id');
    }

    /**
     * @return HasMany<ItineraryEntryComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ItineraryEntryComment::class)->oldest()->oldest('id');
    }

    /**
     * @return HasMany<ItineraryEntryLike, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(ItineraryEntryLike::class);
    }

    /**
     * Junta os comentários (com autor), o número de gostos e se `$user` gostou.
     *
     * @param  Builder<ItineraryEntry>  $query
     */
    public function scopeWithInteractions(Builder $query, ?User $user): void
    {
        $query->with(['comments.user:id,name'])->withCount('likes');

        if ($user) {
            $query->withExists(['likes as liked' => fn ($q) => $q->where('user_id', $user->id)]);
        }
    }

    /**
     * @param  Builder<ItineraryEntry>  $query
     */
    public function scopeWithCoordinates(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('itinerary_entries.*');
        }

        $query->selectRaw('ST_Y(location) AS lat, ST_X(location) AS lon');
    }

    public function setLocation(float $lat, float $lon): static
    {
        // Só números formatados por nós: seguro para interpolar.
        // @phpstan-ignore argument.type
        $this->setAttribute('location', DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', $lon, $lat)));

        return $this;
    }
}
