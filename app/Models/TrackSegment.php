<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Troço de um trilho feito no editor. Os reutilizados guardam o trilho de
 * origem e as frações (0..1) da linha original, para dar crédito ao autor.
 * Se from_fraction > to_fraction, o troço foi percorrido ao contrário.
 *
 * @property int $id
 * @property int $track_id
 * @property int $position
 * @property string $kind
 * @property int|null $source_track_id
 * @property float|null $from_fraction
 * @property float|null $to_fraction
 * @property int $points_count
 * @property float $distance_m
 */
#[Fillable(['position', 'kind', 'source_track_id', 'from_fraction', 'to_fraction', 'points_count', 'distance_m'])]
class TrackSegment extends Model
{
    public const KIND_DRAWN = 'drawn';

    public const KIND_REUSED = 'reused';

    protected function casts(): array
    {
        return [
            'from_fraction' => 'float',
            'to_fraction' => 'float',
            'distance_m' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function sourceTrack(): BelongsTo
    {
        return $this->belongsTo(Track::class, 'source_track_id');
    }
}
