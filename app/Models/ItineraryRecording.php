<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um trilho feito num dia de uma rota (gravado na app ou juntado em GPX). O
 * autor é o dono do trilho, que continua com a visibilidade que tinha.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property int|null $itinerary_track_id
 * @property int $track_id
 */
#[Fillable(['itinerary_id', 'itinerary_track_id'])]
class ItineraryRecording extends Model
{
    /**
     * @return BelongsTo<Itinerary, $this>
     */
    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    /**
     * @return BelongsTo<ItineraryTrack, $this>
     */
    public function leg(): BelongsTo
    {
        return $this->belongsTo(ItineraryTrack::class, 'itinerary_track_id');
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }
}
