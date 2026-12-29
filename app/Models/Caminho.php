<?php

namespace App\Models;

use App\Enums\CaminhoKind;
use App\Enums\TravelMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um Caminho de Santiago ou uma Grande Rota (`kind`), mantido pela equipa do james (ver
 * database/data/caminhos e o comando `james:caminho`).
 *
 * @phpstan-type Text array{title: string, body: string, source_label?: string, source_url?: string}
 *
 * @property int $id
 * @property string $slug
 * @property CaminhoKind $kind
 * @property string $name
 * @property string $starts_at
 * @property string $ends_at
 * @property string $summary
 * @property string|null $best_season
 * @property list<Text> $story
 * @property array<string, list<Text>> $guide
 * @property int $position
 */
#[Fillable(['kind', 'name', 'starts_at', 'ends_at', 'summary', 'best_season', 'story', 'guide', 'position'])]
class Caminho extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'kind' => CaminhoKind::class,
            'story' => 'array',
            'guide' => 'array',
        ];
    }

    /**
     * Planos oficiais: uma rota por modo.
     *
     * @return HasMany<Itinerary, $this>
     */
    public function plans(): HasMany
    {
        return $this->hasMany(Itinerary::class);
    }

    /**
     * @return HasMany<CaminhoPoint, $this>
     */
    public function points(): HasMany
    {
        return $this->hasMany(CaminhoPoint::class);
    }

    public function plan(TravelMode $mode): ?Itinerary
    {
        return $this->plans()->where('mode', $mode->value)->first();
    }
}
