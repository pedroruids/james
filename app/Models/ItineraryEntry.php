<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrada do feed de uma rota: nota, POI ou foto, opcionalmente com local.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property int $user_id
 * @property string $type
 * @property string|null $body
 * @property int|null $poi_id
 * @property string|null $photo_disk
 * @property string|null $photo_path
 */
#[Fillable(['type', 'body', 'poi_id'])]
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
}
