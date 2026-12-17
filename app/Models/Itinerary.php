<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Models\Concerns\HasRatings;
use Database\Factories\ItineraryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rota planeada: um ou mais tracks (etapas de vários dias e/ou tracks
 * opcionais) e um feed de entradas (notas, POIs, fotos).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property ActivityType $activity_type
 * @property Visibility $visibility
 */
#[Fillable(['name', 'description', 'activity_type', 'visibility'])]
class Itinerary extends Model
{
    /** @use HasFactory<ItineraryFactory> */
    use HasFactory, HasRatings;

    protected static function booted(): void
    {
        static::creating(function (Itinerary $itinerary) {
            $itinerary->slug ??= static::uniqueSlug($itinerary->name);
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'rota';
        $slug = $base;

        // "criar" é um caminho da app (/rotas/criar).
        for ($i = 2; $slug === 'criar' || static::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'visibility' => Visibility::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Todos os tracks da rota, pela ordem definida.
     *
     * @return HasMany<ItineraryTrack, $this>
     */
    public function legs(): HasMany
    {
        return $this->hasMany(ItineraryTrack::class)->orderBy('position');
    }

    /**
     * @return HasMany<ItineraryTrack, $this>
     */
    public function stages(): HasMany
    {
        return $this->legs()->where('kind', ItineraryTrack::KIND_STAGE);
    }

    /**
     * @return HasMany<ItineraryTrack, $this>
     */
    public function optionalTracks(): HasMany
    {
        return $this->legs()->where('kind', ItineraryTrack::KIND_OPTIONAL);
    }

    /**
     * @return HasMany<ItineraryEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ItineraryEntry::class)->latest();
    }

    /**
     * Rotas públicas, mais as do próprio utilizador.
     *
     * @param  Builder<Itinerary>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $query->where(function (Builder $q) use ($user) {
            $q->where('visibility', Visibility::Public->value);

            if ($user) {
                $q->orWhere('user_id', $user->id);
            }
        });
    }

    /**
     * Junta à consulta o número de etapas e variantes e a distância das etapas
     * (`stages_count`, `optional_count`, `distance_m`).
     *
     * @param  Builder<Itinerary>  $query
     */
    public function scopeWithTotals(Builder $query): void
    {
        $query->withCount([
            'legs as stages_count' => fn ($q) => $q->where('kind', ItineraryTrack::KIND_STAGE),
            'legs as optional_count' => fn ($q) => $q->where('kind', ItineraryTrack::KIND_OPTIONAL),
        ])->selectSub(
            ItineraryTrack::query()
                ->join('tracks', 'tracks.id', '=', 'itinerary_tracks.track_id')
                ->whereColumn('itinerary_tracks.itinerary_id', 'itineraries.id')
                ->where('itinerary_tracks.kind', ItineraryTrack::KIND_STAGE)
                ->selectRaw('COALESCE(SUM(tracks.distance_m), 0)'),
            'distance_m',
        );
    }

    /**
     * Junta um track à rota, no fim. Um opcional pode ser alternativa a uma etapa.
     */
    public function addLeg(Track $track, string $kind = ItineraryTrack::KIND_STAGE, ?ItineraryTrack $alternativeTo = null, ?string $name = null): ItineraryTrack
    {
        return DB::transaction(function () use ($track, $kind, $alternativeTo, $name) {
            $leg = $this->legs()->create([
                'track_id' => $track->id,
                'kind' => $kind,
                'name' => $name,
                'position' => (int) $this->legs()->max('position') + 1,
                'alternative_to_id' => $kind === ItineraryTrack::KIND_OPTIONAL ? $alternativeTo?->id : null,
            ]);

            $this->renumber();

            return $leg->refresh();
        });
    }

    /**
     * Move um track uma posição para cima (-1) ou para baixo (+1).
     */
    public function moveLeg(ItineraryTrack $leg, int $direction): void
    {
        DB::transaction(function () use ($leg, $direction) {
            $legs = $this->legs()->get()->values();
            $index = $legs->search(fn (ItineraryTrack $l) => $l->id === $leg->id);
            $target = $index === false ? null : $index + ($direction < 0 ? -1 : 1);

            if ($target === null || $target < 0 || $target >= $legs->count()) {
                return;
            }

            $other = $legs[$target];
            [$leg->position, $other->position] = [$other->position, $leg->position];
            $leg->save();
            $other->save();

            $this->renumber();
        });
    }

    /**
     * Posições seguidas (1, 2, 3...) e dias das etapas pela ordem.
     * Os opcionais não têm dia próprio.
     */
    public function renumber(): void
    {
        $day = 0;

        foreach ($this->legs()->get() as $position => $leg) {
            $leg->position = $position + 1;
            $leg->day = $leg->kind === ItineraryTrack::KIND_STAGE ? ++$day : null;
            $leg->save();
        }
    }
}
