<?php

namespace App\Terrain;

/**
 * Altitude do terreno num conjunto de pontos.
 */
interface ElevationProvider
{
    /**
     * @param  list<array{0: float, 1: float}>  $points  [lon, lat]
     * @return list<float|null> altitude em metros (null sem dados, por exemplo no mar)
     */
    public function elevations(array $points): array;
}
