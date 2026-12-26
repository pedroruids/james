<?php

namespace App\Models;

use App\Enums\StopKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Uma paragem planeada numa rota: dormir, comer ou visitar. O nome e o local
 * são copiados do POI, para o plano continuar inteiro se a ficha desaparecer.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property int|null $itinerary_track_id
 * @property int|null $poi_id
 * @property StopKind $kind
 * @property string $name
 * @property string|null $note
 * @property string|null $booking
 * @property Carbon|null $remind_on
 * @property Carbon|null $reminded_at
 */
#[Fillable(['itinerary_track_id', 'poi_id', 'kind', 'name', 'note', 'booking', 'remind_on'])]
#[Hidden(['location'])]
class ItineraryStop extends Model
{
    public const BOOKING_TODO = 'todo';

    public const BOOKING_DONE = 'done';

    protected static function booted(): void
    {
        // Outra data de lembrete: volta a avisar.
        static::updating(function (ItineraryStop $stop) {
            if ($stop->isDirty('remind_on')) {
                $stop->reminded_at = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => StopKind::class,
            'remind_on' => 'date',
            'reminded_at' => 'datetime',
        ];
    }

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
     * @return BelongsTo<Poi, $this>
     */
    public function poi(): BelongsTo
    {
        return $this->belongsTo(Poi::class);
    }

    /**
     * @param  Builder<ItineraryStop>  $query
     */
    public function scopeWithCoordinates(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('itinerary_stops.*');
        }

        $query->selectRaw('ST_Y(itinerary_stops.location) AS lat, ST_X(itinerary_stops.location) AS lon');
    }

    public function setLocation(float $lat, float $lon): static
    {
        // Só números formatados por nós: seguro para interpolar.
        // @phpstan-ignore argument.type
        $this->setAttribute('location', DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', $lon, $lat)));

        return $this;
    }
}
