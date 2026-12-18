<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Carimbo: o "gosto" do james, como o carimbo na credencial do peregrino.
 * Um por pessoa e por coisa carimbada (entrada do feed, comentário, rota ou trilho).
 *
 * @property int $id
 * @property int $user_id
 * @property string $sealable_type
 * @property int $sealable_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Seal extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Carimbos nas entradas indicadas e nos comentários delas.
     *
     * @param  Builder<Seal>  $query
     * @param  Builder<ItineraryEntry>|array<int, int>  $entryIds
     */
    public function scopeForEntries(Builder $query, Builder|array $entryIds): void
    {
        $query->where(function (Builder $q) use ($entryIds) {
            $q->where(fn (Builder $q) => $q->where('sealable_type', 'entry')->whereIn('sealable_id', $entryIds))
                ->orWhere(fn (Builder $q) => $q->where('sealable_type', 'comment')->whereIn(
                    'sealable_id',
                    ItineraryEntryComment::query()->whereIn('itinerary_entry_id', $entryIds)->select('id'),
                ));
        });
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function sealable(): MorphTo
    {
        return $this->morphTo();
    }
}
