<?php

namespace App\Models;

use App\Models\Concerns\HasSeals;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comentário numa entrada do feed.
 *
 * @property int $id
 * @property int $itinerary_entry_id
 * @property int $user_id
 * @property string $body
 */
#[Fillable(['body'])]
class ItineraryEntryComment extends Model
{
    use HasSeals;

    /**
     * @return BelongsTo<ItineraryEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(ItineraryEntry::class, 'itinerary_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
