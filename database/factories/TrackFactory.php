<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<Track>
 */
class TrackFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $lat = fake()->latitude(40.5, 42.0);
        $lon = fake()->longitude(-8.8, -7.5);

        return [
            'user_id' => User::factory(),
            'name' => fake()->sentence(3),
            'activity_type' => ActivityType::Hiking,
            'visibility' => Visibility::Public,
            'source_format' => 'gpx',
            'source_disk' => 'local',
            'source_path' => 'tracks/factory.gpx',
            'points_count' => 2,
            'distance_m' => 1000,
            // @phpstan-ignore argument.type
            'geom' => DB::raw(sprintf(
                "ST_GeomFromText('LINESTRING Z (%F %F 100, %F %F 120)', 4326)",
                $lon, $lat, $lon + 0.01, $lat + 0.005,
            )),
        ];
    }

    public function private(): static
    {
        return $this->state(['visibility' => Visibility::Private]);
    }
}
