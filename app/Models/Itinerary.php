<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\BatteryAssist;
use App\Enums\FeedVisibility;
use App\Enums\ItineraryVisibility;
use App\Enums\MemberRole;
use App\Enums\TravelMode;
use App\Models\Concerns\HasRatings;
use App\Models\Concerns\HasSeals;
use Carbon\CarbonInterface;
use Database\Factories\ItineraryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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
 * @property ItineraryVisibility $visibility
 * @property FeedVisibility $feed_visibility
 * @property string|null $share_token
 * @property int|null $caminho_id
 * @property TravelMode|null $mode
 * @property int|null $source_itinerary_id
 * @property Carbon|null $starts_on
 * @property int|null $battery_wh
 * @property BatteryAssist|null $battery_assist
 */
#[Fillable(['name', 'description', 'activity_type', 'visibility', 'feed_visibility', 'starts_on'])]
#[Hidden(['share_token'])]
class Itinerary extends Model
{
    /** @use HasFactory<ItineraryFactory> */
    use HasFactory, HasRatings, HasSeals;

    /** @var array<int, MemberRole|null> */
    private array $roles = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'visibility' => 'public',
        'feed_visibility' => 'route',
    ];

    protected static function booted(): void
    {
        static::creating(function (Itinerary $itinerary) {
            $itinerary->slug ??= static::uniqueSlug($itinerary->name);
        });

        // As rotas por link precisam de uma chave; muda-se com `regenerateShareToken()`.
        static::saving(function (Itinerary $itinerary) {
            if ($itinerary->visibility === ItineraryVisibility::Unlisted && $itinerary->share_token === null) {
                $itinerary->share_token = Str::random(32);
            }
        });

        // A partida mudou de dia: os lembretes para reservar andam o mesmo.
        static::updated(function (Itinerary $itinerary) {
            $before = $itinerary->getOriginal('starts_on');

            if ($itinerary->wasChanged('starts_on') && $before instanceof CarbonInterface && $itinerary->starts_on !== null) {
                $itinerary->stops()
                    ->where('booking', ItineraryStop::BOOKING_TODO)
                    ->whereNull('reminded_at')
                    ->whereNotNull('remind_on')
                    ->increment('remind_on', (int) $before->diffInDays($itinerary->starts_on));
            }
        });

        // As entradas e os comentários vão em cascata na base: os carimbos deles também.
        static::deleting(function (Itinerary $itinerary) {
            $entryIds = ItineraryEntry::query()->where('itinerary_id', $itinerary->id)->select('id');
            Seal::query()->forEntries($entryIds)->delete();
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
            'visibility' => ItineraryVisibility::class,
            'feed_visibility' => FeedVisibility::class,
            'mode' => TravelMode::class,
            'starts_on' => 'date',
            'battery_wh' => 'integer',
            'battery_assist' => BatteryAssist::class,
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
     * O Caminho de que esta rota é o plano oficial.
     *
     * @return BelongsTo<Caminho, $this>
     */
    public function caminho(): BelongsTo
    {
        return $this->belongsTo(Caminho::class);
    }

    /**
     * Plano oficial de que esta rota é cópia.
     *
     * @return BelongsTo<Itinerary, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_itinerary_id');
    }

    /**
     * Rotas dos utilizadores: os planos oficiais têm a secção Caminhos.
     *
     * @param  Builder<Itinerary>  $query
     */
    public function scopeWithoutOfficial(Builder $query): void
    {
        $query->whereNull('itineraries.caminho_id');
    }

    /**
     * As que a pessoa ainda não deu por terminadas.
     *
     * @param  Builder<Itinerary>  $query
     */
    public function scopeNotEndedBy(Builder $query, User $user): void
    {
        $query->whereDoesntHave('entries', fn (Builder $q) => $q
            ->where('type', ItineraryEntry::TYPE_END)
            ->where('user_id', $user->id));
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
     * Onde se vai dormir, comer e o que se vai visitar.
     *
     * @return HasMany<ItineraryStop, $this>
     */
    public function stops(): HasMany
    {
        return $this->hasMany(ItineraryStop::class);
    }

    /**
     * Convidados da rota.
     *
     * @return HasMany<ItineraryMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ItineraryMember::class);
    }

    /**
     * Links de convite ativos.
     *
     * @return HasMany<ItineraryInvite, $this>
     */
    public function invites(): HasMany
    {
        return $this->hasMany(ItineraryInvite::class);
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id === $this->user_id;
    }

    /**
     * Papel de um convidado, ou null se não for convidado (o dono não é convidado).
     */
    public function roleOf(?User $user): ?MemberRole
    {
        if ($user === null) {
            return null;
        }

        // Guardado por pedido: a página pergunta muitas vezes (uma por entrada do feed).
        if (! array_key_exists($user->id, $this->roles)) {
            $this->roles[$user->id] = $this->members()->where('user_id', $user->id)->first()?->role;
        }

        return $this->roles[$user->id];
    }

    /**
     * Junta (ou promove) um convidado. Um convite nunca tira o que a pessoa já
     * tinha (salvo `downgrade`), e o dono não passa a convidado.
     */
    public function addMember(User $user, MemberRole $role, ?User $invitedBy = null, bool $downgrade = false): ?ItineraryMember
    {
        if ($this->isOwnedBy($user)) {
            return null;
        }

        $member = $this->members()->firstOrNew(['user_id' => $user->id]);
        if (! $member->exists) {
            $member->invited_by_id = $invitedBy?->id;
        }
        if (! $member->exists || $downgrade || $role->isAbove($member->role)) {
            $member->role = $role;
        }
        $member->save();
        unset($this->roles[$user->id]);

        return $member;
    }

    /** O início da rota de uma pessoa, se já começou. */
    public function startOf(User $user): ?ItineraryEntry
    {
        return $this->entries()
            ->where('type', ItineraryEntry::TYPE_START)
            ->where('user_id', $user->id)
            ->first();
    }

    /** O fim da rota de uma pessoa, se já terminou (no último dia ou antes). */
    public function endOf(User $user): ?ItineraryEntry
    {
        return $this->entries()
            ->where('type', ItineraryEntry::TYPE_END)
            ->where('user_id', $user->id)
            ->first();
    }

    public function regenerateShareToken(): void
    {
        $this->share_token = Str::random(32);
        $this->save();
    }

    /**
     * @return HasMany<ItineraryEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ItineraryEntry::class)->latest();
    }

    /**
     * Rotas que aparecem nas listas: públicas, as do próprio utilizador e
     * aquelas para que foi convidado. As rotas por link não aparecem.
     *
     * @param  Builder<Itinerary>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $query->where(function (Builder $q) use ($user) {
            $q->where('itineraries.visibility', ItineraryVisibility::Public->value);

            if ($user) {
                $q->orWhere('itineraries.user_id', $user->id)
                    ->orWhereIn('itineraries.id', ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id));
            }
        });
    }

    /**
     * Rotas para que o utilizador foi convidado.
     *
     * @param  Builder<Itinerary>  $query
     */
    public function scopeSharedWith(Builder $query, User $user): void
    {
        $query->whereIn('itineraries.id', ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id));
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
