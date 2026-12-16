<?php

namespace Tests\Feature\Tracks;

use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracks_can_be_filtered_by_bounding_box(): void
    {
        $porto = $this->trackAt(41.15, -8.61);
        $this->trackAt(42.88, -8.54); // Santiago de Compostela

        $this->getJson('/api/tracks?bbox=-8.7,41.1,-8.5,41.2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $porto->id)
            ->assertJsonPath('data.0.geometry.type', 'LineString');
    }

    public function test_invalid_bounding_boxes_are_rejected(): void
    {
        $this->getJson('/api/tracks?bbox=1,2,3')->assertUnprocessable()->assertJsonValidationErrors('bbox');
        $this->getJson('/api/tracks?bbox=10,0,5,1')->assertUnprocessable();
    }

    public function test_private_tracks_are_hidden_from_the_api(): void
    {
        $track = Track::factory()->private()->create();

        $this->getJson('/api/tracks')->assertJsonCount(0, 'data');
        $this->getJson("/api/tracks/{$track->id}")->assertForbidden();
    }

    public function test_a_track_is_returned_with_full_geometry(): void
    {
        $track = Track::factory()->create();

        $this->getJson("/api/tracks/{$track->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $track->id)
            ->assertJsonCount(2, 'data.geometry.coordinates')
            ->assertJsonCount(4, 'data.bbox');
    }

    public function test_approved_pois_are_returned_as_geojson(): void
    {
        $this->seed(PoiCategorySeeder::class);
        $albergue = PoiCategory::where('slug', 'albergue')->first();

        $this->poi($albergue, 'Albergue de Vilarinho', 41.293, -8.640, 'approved');
        $this->poi($albergue, 'Proposta da comunidade', 41.294, -8.641, 'pending');

        $this->getJson('/api/pois?bbox=-8.7,41.2,-8.6,41.3&category=albergue')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonCount(1, 'features')
            ->assertJsonPath('features.0.properties.name', 'Albergue de Vilarinho')
            ->assertJsonPath('features.0.geometry.coordinates', [-8.64, 41.293]);

        $this->getJson('/api/pois')->assertUnprocessable();
    }

    public function test_the_stamp_filter_includes_every_place_that_stamps(): void
    {
        $this->seed(PoiCategorySeeder::class);
        $albergue = PoiCategory::where('slug', 'albergue')->first();
        $cafe = PoiCategory::where('slug', 'cafe')->first();

        $this->poi($albergue, 'Albergue de Vilarinho', 41.293, -8.640, 'approved')->forceFill(['stamps' => true])->save();
        $this->poi($cafe, 'Café que carimba', 41.294, -8.641, 'approved')->forceFill(['stamps' => true])->save();
        $this->poi($cafe, 'Café sem carimbo', 41.295, -8.642, 'approved');

        $this->getJson('/api/pois?bbox=-8.7,41.2,-8.6,41.3&category=carimbo')
            ->assertOk()
            ->assertJsonCount(2, 'features')
            ->assertJsonPath('features.0.properties.stamps', true);
    }

    private function trackAt(float $lat, float $lon): Track
    {
        return Track::factory()->create([
            'geom' => DB::raw(sprintf(
                "ST_GeomFromText('LINESTRING Z (%F %F 0, %F %F 0)', 4326)",
                $lon, $lat, $lon + 0.01, $lat + 0.01,
            )),
        ]);
    }

    private function poi(PoiCategory $category, string $name, float $lat, float $lon, string $status): Poi
    {
        $poi = new Poi(['poi_category_id' => $category->id, 'name' => $name]);
        $poi->forceFill(['status' => $status, 'source' => 'admin'])->setLocation($lat, $lon)->save();

        return $poi;
    }
}
