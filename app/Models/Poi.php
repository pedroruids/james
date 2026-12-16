<?php

namespace App\Models;

use App\Models\Concerns\HasRatings;
use Database\Factories\PoiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ponto de interesse: dormir, comer, água, monumentos, oficinas...
 * Carregado pela equipa (source=admin) ou pela comunidade (source=community,
 * fica pending até ser aprovado).
 *
 * @property int $id
 * @property int $poi_category_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $description
 * @property float|null $elevation_m
 * @property string|null $address
 * @property string|null $website
 * @property string|null $phone
 * @property int|null $owner_id
 * @property string|null $opening_hours
 * @property bool $stamps
 * @property string $source
 * @property string|null $source_ref
 * @property string $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['poi_category_id', 'name', 'description', 'elevation_m', 'address', 'website', 'phone', 'opening_hours', 'stamps'])]
#[Hidden(['location'])]
class Poi extends Model
{
    /** @use HasFactory<PoiFactory> */
    use HasFactory, HasRatings;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_COMMUNITY = 'community';

    /** Importado do OpenStreetMap (ver `source_ref`). */
    public const SOURCE_OSM = 'osm';

    protected function casts(): array
    {
        return [
            'elevation_m' => 'float',
            'stamps' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Aprovados, mais as propostas do próprio utilizador (o admin vê tudo).
     *
     * @param  Builder<Poi>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->is_admin) {
            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('status', self::STATUS_APPROVED);

            if ($user) {
                $q->orWhere('user_id', $user->id);
            }
        });
    }

    /**
     * Aprova ou rejeita uma proposta.
     */
    public function review(User $reviewer, string $status, ?string $note = null): void
    {
        $this->forceFill([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ])->save();
    }

    /**
     * @return BelongsTo<PoiCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PoiCategory::class, 'poi_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Quem gere a ficha (o dono do sítio), se houver.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<PoiClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(PoiClaim::class);
    }

    /**
     * @param  Builder<Poi>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', self::STATUS_APPROVED);
    }

    /**
     * @param  Builder<Poi>  $query
     * @param  array{0: float, 1: float, 2: float, 3: float}  $bbox
     */
    public function scopeInBbox(Builder $query, array $bbox): void
    {
        $query->whereRaw('location && ST_MakeEnvelope(?, ?, ?, ?, 4326)', $bbox);
    }

    /**
     * @param  Builder<Poi>  $query
     */
    public function scopeWithCoordinates(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('pois.*');
        }

        $query->addSelect(DB::raw('ST_Y(location) AS lat'), DB::raw('ST_X(location) AS lon'));
    }

    public function setLocation(float $lat, float $lon): static
    {
        // Só números formatados por nós: seguro para interpolar.
        // @phpstan-ignore argument.type
        $this->setAttribute('location', DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', $lon, $lat)));

        return $this;
    }
}
