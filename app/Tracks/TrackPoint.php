<?php

namespace App\Tracks;

use DateTimeImmutable;

final readonly class TrackPoint
{
    public function __construct(
        public float $lat,
        public float $lon,
        public ?float $elevation = null,
        public ?DateTimeImmutable $time = null,
        public ?int $heartRate = null,
    ) {}
}
