<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $icon
 * @property string $group
 */
#[Fillable(['slug', 'name', 'icon', 'group'])]
class PoiCategory extends Model
{
    /**
     * @return HasMany<Poi, $this>
     */
    public function pois(): HasMany
    {
        return $this->hasMany(Poi::class);
    }
}
