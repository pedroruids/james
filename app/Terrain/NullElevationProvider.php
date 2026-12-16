<?php

namespace App\Terrain;

/**
 * Sem modelo de terreno configurado: nenhuma altitude.
 */
class NullElevationProvider implements ElevationProvider
{
    public function elevations(array $points): array
    {
        return array_fill(0, count($points), null);
    }
}
