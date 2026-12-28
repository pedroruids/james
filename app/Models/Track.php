<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Models\Concerns\HasSeals;
use Database\Factories\TrackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Um trilho gravado ou planeado (GPX/FIT). A geometria (PostGIS) está em
 * `geom` e nunca é serializada diretamente: usa os scopes withGeoJson().
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property ActivityType $activity_type
 * @property Visibility $visibility
 * @property string|null $client_ref
 * @property string $source_format
 * @property string $source_disk
 * @property string $source_path
 * @property int $points_count
 * @property float $distance_m
 * @property float|null $elevation_gain_m
 * @property float|null $elevation_loss_m
 * @property float|null $min_elevation_m
 * @property float|null $max_elevation_m
 * @property int|null $duration_s
 * @property Carbon|null $started_at
 * @property Carbon|null $pois_searched_at
 * @property Carbon|null $pois_requested_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'description', 'activity_type', 'visibility'])]
#[Hidden(['geom', 'source_disk', 'source_path', 'client_ref', 'pois_searched_at', 'pois_requested_at'])]
class Track extends Model
{
    /** @use HasFactory<TrackFactory> */
    use HasFactory, HasSeals;

    protected static function booted(): void
    {
        // A entrada do feed vai em cascata na base: os carimbos dos comentários também.
        static::deleting(function (Track $track) {
            Seal::query()->forEntries(ItineraryEntry::query()->where('track_id', $track->id)->select('id'))->delete();
        });
    }

    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'visibility' => Visibility::class,
            'distance_m' => 'float',
            'elevation_gain_m' => 'float',
            'elevation_loss_m' => 'float',
            'min_elevation_m' => 'float',
            'max_elevation_m' => 'float',
            'started_at' => 'datetime',
            'pois_searched_at' => 'datetime',
            'pois_requested_at' => 'datetime',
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
     * Troços (desenhados ou reutilizados), só nos trilhos feitos no editor.
     *
     * @return HasMany<TrackSegment, $this>
     */
    public function segments(): HasMany
    {
        return $this->hasMany(TrackSegment::class)->orderBy('position');
    }

    /**
     * O dia da rota em que este trilho foi feito.
     *
     * @return HasOne<ItineraryRecording, $this>
     */
    public function recording(): HasOne
    {
        return $this->hasOne(ItineraryRecording::class);
    }

    /**
     * Trilhos públicos, mais os privados do próprio utilizador.
     *
     * @param  Builder<Track>  $query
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
     * Trilhos que intersetam a caixa [oeste, sul, este, norte] em graus.
     *
     * @param  Builder<Track>  $query
     * @param  array{0: float, 1: float, 2: float, 3: float}  $bbox
     */
    public function scopeInBbox(Builder $query, array $bbox): void
    {
        $query->whereRaw('geom && ST_MakeEnvelope(?, ?, ?, ?, 4326)', $bbox);
    }

    /**
     * Junta a geometria como GeoJSON (coluna `geojson`) e a caixa envolvente.
     * Com tolerância (graus), simplifica a linha para listas e mapas gerais.
     *
     * @param  Builder<Track>  $query
     */
    public function scopeWithGeoJson(Builder $query, ?float $tolerance = null): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('tracks.*');
        }

        if ($tolerance) {
            $query->selectRaw('ST_AsGeoJSON(ST_Simplify(geom, ?), 6) AS geojson', [$tolerance]);
        } else {
            $query->selectRaw('ST_AsGeoJSON(geom, 6) AS geojson');
        }

        $query->selectRaw('ST_XMin(geom) AS bbox_west, ST_YMin(geom) AS bbox_south, ST_XMax(geom) AS bbox_east, ST_YMax(geom) AS bbox_north');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function geoJsonGeometry(): ?array
    {
        $raw = $this->getAttribute('geojson');

        return is_string($raw) ? json_decode($raw, true) : null;
    }

    /**
     * Pontos [lon, lat, altitude], disponíveis depois de withGeoJson(). Sem
     * altitude no ficheiro de origem, a base guarda 0: aí vão só [lon, lat].
     *
     * @return list<list<float>>
     */
    public function coordinates(): array
    {
        $raw = $this->geoJsonGeometry()['coordinates'] ?? null;
        $length = $this->max_elevation_m === null ? 2 : 3;

        $coordinates = [];
        foreach (is_array($raw) ? $raw : [] as $point) {
            if (is_array($point) && count($point) >= 2) {
                $coordinates[] = array_values(array_map('floatval', array_slice($point, 0, $length)));
            }
        }

        return $coordinates;
    }

    /**
     * [oeste, sul, este, norte], disponível depois de withGeoJson().
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public function bbox(): ?array
    {
        $values = [
            $this->getAttribute('bbox_west'),
            $this->getAttribute('bbox_south'),
            $this->getAttribute('bbox_east'),
            $this->getAttribute('bbox_north'),
        ];

        if (in_array(null, $values, true)) {
            return null;
        }

        [$west, $south, $east, $north] = array_map('floatval', $values);

        return [$west, $south, $east, $north];
    }
}
