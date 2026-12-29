<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * O tempo habitual num ponto (arredondado a 0,1°), mês a mês.
 *
 * @phpstan-type Month array{temp_max: float, temp_min: float, rain_mm: int, rain_days: int, hot_days: int, frost_days: int}
 *
 * @property int $id
 * @property string $lat
 * @property string $lon
 * @property list<Month> $months de janeiro a dezembro
 */
#[Fillable(['lat', 'lon', 'months'])]
class Climate extends Model
{
    protected function casts(): array
    {
        return ['months' => 'array'];
    }
}
