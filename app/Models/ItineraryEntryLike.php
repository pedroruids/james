<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gosto numa entrada do feed (um por pessoa).
 *
 * @property int $id
 * @property int $itinerary_entry_id
 * @property int $user_id
 */
class ItineraryEntryLike extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
