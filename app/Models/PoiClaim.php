<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pedido de alguém para gerir a ficha de um POI (por ser o dono do sítio).
 *
 * @property int $id
 * @property int $poi_id
 * @property int $user_id
 * @property string $message
 * @property string $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon|null $created_at
 */
#[Fillable(['message'])]
class PoiClaim extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Poi, $this>
     */
    public function poi(): BelongsTo
    {
        return $this->belongsTo(Poi::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Aprovar dá a ficha ao requerente e recusa os outros pedidos pendentes.
     */
    public function review(User $reviewer, string $status, ?string $note = null): void
    {
        DB::transaction(function () use ($reviewer, $status, $note) {
            $this->forceFill([
                'status' => $status,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            if ($status !== self::STATUS_APPROVED) {
                return;
            }

            $this->poi->forceFill(['owner_id' => $this->user_id])->save();

            self::query()
                ->where('poi_id', $this->poi_id)
                ->where('status', self::STATUS_PENDING)
                ->whereKeyNot($this->id)
                ->update([
                    'status' => self::STATUS_REJECTED,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => now(),
                    'review_note' => 'A ficha foi entregue a outra pessoa.',
                ]);
        });
    }
}
