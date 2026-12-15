<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'description', 'activity_type', 'visibility'])]
#[Hidden(['geom', 'source_disk', 'source_path'])]
class Track extends Model
{
    use HasFactory;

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
        $query->whereRaw('geom && ST_MakeEnvelope(?, ?, ?, ?, 4326)', array_values($bbox));
    }

    /**
     * Junta a geometria como GeoJSON (coluna `geojson`). Com tolerância
     * (graus), simplifica a linha para listas e mapas gerais.
     *
     * @param  Builder<Track>  $query
     */
    public function scopeWithGeoJson(Builder $query, ?float $tolerance = null): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('tracks.*');
        }

        $geom = $tolerance ? sprintf('ST_Simplify(geom, %F)', $tolerance) : 'geom';

        $query->addSelect(DB::raw("ST_AsGeoJSON({$geom}, 6) AS geojson"))
            ->addSelect(DB::raw('ST_AsGeoJSON(ST_Envelope(geom)) AS bbox_geojson'));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function geoJsonGeometry(): ?array
    {
        $raw = $this->getAttribute('geojson');

        return $raw ? json_decode($raw, true) : null;
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public function bbox(): ?array
    {
        $raw = $this->getAttribute('bbox_geojson');
        if (! $raw) {
            return null;
        }

        $geometry = json_decode($raw, true);
        $coords = $geometry['type'] === 'Point'
            ? [$geometry['coordinates']]
            : $geometry['coordinates'][0];

        $lons = array_column($coords, 0);
        $lats = array_column($coords, 1);

        return [min($lons), min($lats), max($lons), max($lats)];
    }
}
