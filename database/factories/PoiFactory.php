<?php

namespace Database\Factories;

use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<Poi>
 */
class PoiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'poi_category_id' => fn () => PoiCategory::query()->firstOrCreate(
                ['slug' => 'albergue'],
                ['name' => 'Albergue', 'group' => 'dormir', 'icon' => 'bed-double'],
            )->id,
            'user_id' => User::factory(),
            'name' => fake()->company(),
            'source' => Poi::SOURCE_COMMUNITY,
            'status' => Poi::STATUS_APPROVED,
            // @phpstan-ignore argument.type
            'location' => DB::raw(sprintf(
                'ST_SetSRID(ST_MakePoint(%F, %F), 4326)',
                fake()->longitude(-8.8, -7.5),
                fake()->latitude(40.5, 42.0),
            )),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => Poi::STATUS_PENDING]);
    }

    public function at(float $lat, float $lon): static
    {
        // @phpstan-ignore argument.type
        return $this->state(['location' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', $lon, $lat))]);
    }
}
