<?php

namespace App\Tracks\Editor;

use App\Tracks\TrackPoint;

/**
 * Parte de um trilho entre duas frações (0..1) da linha. Se from > to,
 * os pontos vêm no sentido contrário ao do trilho original. Sem `trackId`, é um
 * troço novo (ex.: a ligação de casa ao Caminho).
 */
final readonly class TrackSlice
{
    /**
     * @param  list<TrackPoint>  $points
     */
    public function __construct(
        public ?int $trackId,
        public float $fromFraction,
        public float $toFraction,
        public array $points,
        public float $distanceM,
    ) {}

    public function reversed(): bool
    {
        return $this->fromFraction > $this->toFraction;
    }

    /**
     * @return list<list<float>> [lon, lat, altitude?]
     */
    public function coordinates(): array
    {
        return TrackComposer::coordinates($this->points);
    }
}
