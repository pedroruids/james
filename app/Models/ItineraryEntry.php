<?php

namespace App\Models;

use App\Models\Concerns\HasSeals;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Entrada do feed: nota, POI ou foto de uma rota (opcionalmente com local), ou
 * um trilho carregado (`track`, sem rota, ligado ao trilho). Uma entrada `start`
 * diz que a pessoa começou a rota, e quando: é o único registo disso, por isso
 * apagá-la é anular o início. Uma entrada `end` diz, da mesma maneira, que a
 * pessoa terminou (`body` é o motivo): apagá-la é continuar a rota.
 *
 * @property int $id
 * @property int|null $itinerary_id
 * @property int|null $track_id
 * @property int $user_id
 * @property string $type
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property int|null $itinerary_track_id
 * @property string|null $title
 * @property string|null $body
 * @property int|null $poi_id
 * @property string|null $photo_disk
 * @property string|null $photo_path
 * @property string|null $client_ref
 */
#[Fillable(['type', 'title', 'body', 'poi_id', 'itinerary_track_id'])]
#[Hidden(['location', 'photo_disk', 'photo_path', 'client_ref'])]
class ItineraryEntry extends Model
{
    use HasSeals;

    protected static function booted(): void
    {
        // Os comentários vão em cascata na base: os carimbos deles também.
        static::deleting(function (ItineraryEntry $entry) {
            Seal::query()->forEntries([$entry->id])->delete();

            // Sem início também não há fim.
            if ($entry->type === self::TYPE_START) {
                $entry->itinerary?->endOf($entry->user)?->delete();
            }
        });
    }

    public const TYPE_NOTE = 'note';

    public const TYPE_POI = 'poi';

    public const TYPE_PHOTO = 'photo';

    public const TYPE_TRACK = 'track';

    public const TYPE_START = 'start';

    public const TYPE_END = 'end';

    /** Dizem onde a pessoa anda: só para o dono e os convidados da rota. */
    public const INSIDER_TYPES = [self::TYPE_START, self::TYPE_END];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** Publica no feed um trilho acabado de carregar. */
    public static function forTrack(Track $track): self
    {
        $entry = new self(['type' => self::TYPE_TRACK, 'title' => $track->name]);
        $entry->user_id = $track->user_id;
        $entry->track_id = $track->id;
        $entry->save();

        return $entry;
    }

    /**
     * @return BelongsTo<Itinerary, $this>
     */
    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    /**
     * Trilho carregado (entradas `track`).
     *
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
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
     * Dono do sítio onde a entrada está: o da rota, ou o autor do trilho carregado.
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->itinerary_id !== null
            ? $this->itinerary->isOwnedBy($user)
            : $this->user_id === $user->id;
    }

    /**
     * @return HasMany<ItineraryEntryComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ItineraryEntryComment::class)->oldest()->oldest('id');
    }

    /**
     * Junta os comentários (com autor e carimbos), os carimbos da entrada e se `$user` carimbou.
     *
     * @param  Builder<ItineraryEntry>  $query
     */
    public function scopeWithInteractions(Builder $query, ?User $user): void
    {
        $query
            ->with([
                'comments' => fn ($q) => $q->withSeals($user),
                'comments.user:id,name',
            ])
            ->withSeals($user);
    }

    /**
     * Deixa de fora os inícios e fins de rotas em que a pessoa não entra: dizem que ela
     * está fora de casa, por isso são só para o dono e os convidados, mesmo numa
     * rota pública (como o plano dos dias).
     *
     * @param  Builder<ItineraryEntry>  $query
     */
    public function scopeSeenBy(Builder $query, ?User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNotIn('itinerary_entries.type', self::INSIDER_TYPES)
            ->when($user, fn (Builder $q, User $user) => $q
                ->orWhereIn('itinerary_entries.itinerary_id', Itinerary::query()->select('id')->where('user_id', $user->id))
                ->orWhereIn('itinerary_entries.itinerary_id', ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id))));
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
