<?php

namespace App\Models;

use App\Enums\TravelMode;
use Illuminate\Database\Eloquent\Model;

/**
 * Um ponto de um Caminho: o que ver (highlight) ou um aviso (alert).
 * Sem modo, serve para quem vai a pé e de bicicleta.
 *
 * @property int $id
 * @property int $caminho_id
 * @property string $kind
 * @property TravelMode|null $mode
 * @property string $title
 * @property string $body
 * @property string|null $category
 * @property string|null $source_url
 * @property bool $confirmed
 */
class CaminhoPoint extends Model
{
    public const KIND_HIGHLIGHT = 'highlight';

    public const KIND_ALERT = 'alert';

    protected function casts(): array
    {
        return [
            'mode' => TravelMode::class,
            'confirmed' => 'boolean',
        ];
    }
}
