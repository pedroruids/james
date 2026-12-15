<?php

namespace App\Tracks;

final readonly class ParsedTrack
{
    /**
     * @param  list<TrackPoint>  $points
     */
    public function __construct(
        public string $format,
        public array $points,
        public ?string $name = null,
        public ?string $description = null,
    ) {}
}
