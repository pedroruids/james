<?php

namespace Tests\Feature\Itineraries;

use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ItineraryViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_itinerary_page_shows_stages_totals_and_pois_around(): void
    {
        $this->seed(PoiCategorySeeder::class);
        $itinerary = Itinerary::factory()->create(['name' => 'Caminho Português Central']);

        $day1 = $this->track(41.14, -8.61, 27000, 300);
        $day2 = $this->track(41.29, -8.64, 28000, 250);
        $variant = $this->track(41.30, -8.70, 5000, 100);

        $itinerary->addLeg($day1, name: 'Porto → Vilarinho');
        $stage2 = $itinerary->addLeg($day2);
        $itinerary->addLeg($variant, 'optional', $stage2);

        // Um albergue junto ao dia 1, outro longe de tudo.
        $this->poi('albergue', 41.141, -8.605);
        $this->poi('albergue', 42.88, -8.54);

        $this->get(route('itineraries.show', $itinerary))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('itineraries/show')
                ->where('canEdit', false)
                ->where('itinerary.name', 'Caminho Português Central')
                ->where('itinerary.totals.stages', 2)
                ->where('itinerary.totals.optional', 1)
                ->where('itinerary.totals.distance_m', 55000)
                ->where('itinerary.totals.elevation_gain_m', 550)
                ->has('itinerary.legs', 3)
                ->where('itinerary.legs.0.label', 'Dia 1')
                ->where('itinerary.legs.0.name', 'Porto → Vilarinho')
                ->where('itinerary.legs.0.track.geometry.type', 'LineString')
                ->where('itinerary.legs.2.label', 'Variante 1')
                ->where('itinerary.legs.2.alternative_to_label', 'Dia 2')
                ->where('itinerary.poi_groups.'.$itinerary->legs()->first()->id.'.dormir', 1)
            );
    }

    public function test_pois_around_are_counted_once_and_only_inside_the_corridor(): void
    {
        $this->seed(PoiCategorySeeder::class);
        config(['james.poi_corridor_m' => 500]);
        $itinerary = Itinerary::factory()->create();

        // Linha para norte com ~100 pontos (é partida em vários pedaços na consulta).
        $line = array_map(fn (int $i) => [-8.6, 41.0 + $i * 0.002, 100.0], range(0, 100));
        $leg = $itinerary->addLeg(Track::factory()->along($line)->create());

        // A 41 N, 0,001 graus de longitude são ~84 m: 0,0058 fica a ~487 m e 0,0061 a ~512 m.
        $this->poi('albergue', 41.1, -8.6);
        $this->poi('albergue', 41.1, -8.6 + 0.0058);
        $this->poi('albergue', 41.05, -8.6 - 0.0058);
        $this->poi('albergue', 41.1, -8.6 + 0.0061);
        // Para lá do fim da linha: 0,0044 graus são ~489 m e 0,0046 ~511 m.
        $this->poi('albergue', 41.2 + 0.0044, -8.6);
        $this->poi('albergue', 41.2 + 0.0046, -8.6);

        $this->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page->where("itinerary.poi_groups.{$leg->id}.dormir", 4));
    }

    public function test_private_itineraries_are_hidden(): void
    {
        $itinerary = Itinerary::factory()->private()->create();

        $this->get(route('itineraries.show', $itinerary))->assertForbidden();
        $this->getJson("/api/itineraries/{$itinerary->slug}")->assertForbidden();
        $this->get(route('itineraries.index'))->assertInertia(fn (Assert $page) => $page->has('itineraries.data', 0));

        $this->actingAs($itinerary->user)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('canEdit', true));
        $this->get(route('itineraries.index'))->assertInertia(fn (Assert $page) => $page->has('itineraries.data', 1));
    }

    public function test_the_index_lists_distance_and_stage_counts(): void
    {
        $itinerary = Itinerary::factory()->create();
        $stage = $itinerary->addLeg($this->track(41.1, -8.6, 10000, 0));
        $itinerary->addLeg($this->track(41.2, -8.6, 4000, 0), 'optional', $stage);

        $this->get(route('itineraries.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('itineraries/index')
                ->where('itineraries.data.0.stages_count', 1)
                ->where('itineraries.data.0.optional_count', 1)
                ->where('itineraries.data.0.distance_m', 10000)
            );
    }

    public function test_the_planner_lists_reusable_tracks(): void
    {
        $user = User::factory()->create();
        $itinerary = Itinerary::factory()->for($user)->create();
        Track::factory()->for($user)->private()->create(['name' => 'O meu']);
        Track::factory()->create(['name' => 'Público']);
        Track::factory()->private()->create(['name' => 'Privado de outro']);

        $this->actingAs($user)->get(route('itineraries.edit', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->component('itineraries/edit')
                ->has('availableTracks', 2)
                ->where('availableTracks.0.name', 'O meu')
                ->where('availableTracks.0.mine', true)
                ->has('poiCategories')
            );
    }

    public function test_the_whole_itinerary_downloads_as_one_gpx(): void
    {
        $itinerary = Itinerary::factory()->create(['name' => 'Gerês em 2 dias']);
        $stage = $itinerary->addLeg($this->track(41.7, -8.1, 1000, 0), name: 'Subida');
        $itinerary->addLeg($this->track(41.8, -8.2, 1000, 0), 'optional', $stage);

        $response = $this->get(route('itineraries.download', $itinerary))->assertOk();

        $this->assertStringContainsString('application/gpx+xml', $response->headers->get('Content-Type'));
        $gpx = $response->getContent();
        $this->assertSame(2, substr_count($gpx, '<trk>'));
        $this->assertStringContainsString('<name>Dia 1 · Subida</name>', $gpx);
        $this->assertStringContainsString('<type>optional</type>', $gpx);
        $this->assertStringContainsString('lat="41.7000000" lon="-8.1000000"', $gpx);
    }

    public function test_the_api_returns_the_itinerary(): void
    {
        $itinerary = Itinerary::factory()->create();
        $itinerary->addLeg($this->track(41.1, -8.6, 1000, 10));

        $this->getJson("/api/itineraries/{$itinerary->slug}")
            ->assertOk()
            ->assertJsonPath('data.slug', $itinerary->slug)
            ->assertJsonPath('data.legs.0.label', 'Dia 1')
            ->assertJsonPath('data.legs.0.track.geometry.type', 'LineString');
    }

    private function track(float $lat, float $lon, float $distance, float $gain): Track
    {
        return Track::factory()->create([
            'distance_m' => $distance,
            'elevation_gain_m' => $gain,
            'geom' => DB::raw(sprintf(
                "ST_GeomFromText('LINESTRING Z (%F %F 10, %F %F 20)', 4326)",
                $lon, $lat, $lon + 0.01, $lat + 0.01,
            )),
        ]);
    }

    private function poi(string $category, float $lat, float $lon): void
    {
        $poi = new Poi([
            'poi_category_id' => PoiCategory::where('slug', $category)->value('id'),
            'name' => 'POI',
        ]);
        $poi->forceFill(['status' => 'approved', 'source' => 'admin'])->setLocation($lat, $lon)->save();
    }
}
