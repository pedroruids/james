<?php

namespace App\Strava;

use App\Enums\ActivityType;

/**
 * Traduz a modalidade que vem no activities.csv do Strava ("Gravel Ride",
 * "Hike"...) para as atividades do james.
 */
class StravaSport
{
    public static function toActivityType(string $sport): ActivityType
    {
        // "Gravel Ride", "GravelRide" e "gravel_ride" são a mesma coisa.
        $key = (string) preg_replace('/[^a-z]/', '', strtolower($sport));

        return match ($key) {
            'ride', 'ebikeride', 'velomobile', 'handcycle' => ActivityType::Road,
            'gravelride' => ActivityType::Gravel,
            'mountainbikeride', 'emountainbikeride' => ActivityType::Mtb,
            'run', 'trailrun' => ActivityType::Running,
            'hike', 'snowshoe' => ActivityType::Hiking,
            'walk' => ActivityType::Walking,
            default => ActivityType::Other,
        };
    }
}
