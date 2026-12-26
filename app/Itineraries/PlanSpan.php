<?php

namespace App\Itineraries;

/**
 * A parte de um Caminho que se vai fazer: de onde a onde, em metros desde o
 * início do plano oficial, e a ligação até lá para quem parte de fora dele.
 */
final readonly class PlanSpan
{
    /**
     * @param  list<array{0: float, 1: float}>  $link  caminho [lon, lat] desde a partida até à entrada no Caminho
     */
    public function __construct(
        public float $from,
        public ?float $to = null,
        public ?string $fromName = null,
        public ?string $toName = null,
        public array $link = [],
        public ?string $linkFromName = null,
    ) {}
}
