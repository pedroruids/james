<?php

namespace App\Models;

use App\Enums\MemberRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Convidado de uma rota.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property int $user_id
 * @property MemberRole $role
 * @property int|null $invited_by_id
 */
#[Fillable(['user_id', 'role', 'invited_by_id'])]
class ItineraryMember extends Model
{
    protected function casts(): array
    {
        return ['role' => MemberRole::class];
    }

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
}
