<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Enums\ItineraryVisibility;
use App\Models\Itinerary;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Itinerary>
 */
class ItineraryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->sentence(3),
            'activity_type' => ActivityType::Pilgrimage,
            'visibility' => ItineraryVisibility::Public,
        ];
    }

    public function private(): static
    {
        return $this->state(['visibility' => ItineraryVisibility::Private]);
    }

    public function unlisted(): static
    {
        return $this->state(['visibility' => ItineraryVisibility::Unlisted]);
    }
}
