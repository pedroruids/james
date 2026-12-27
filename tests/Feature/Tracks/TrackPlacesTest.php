<?php

namespace Tests\Feature\Tracks;

use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\TrackPlace;
use App\Models\User;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Sítios juntos a um trilho: procurar perto, juntar à mão e levá-los no aparelho ou numa rota.
 */
class TrackPlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PoiCategorySeeder::class);
        Http::preventStrayRequests();
        $this->actingAs($this->user = User::factory()->create());
    }

    /** ~11 km para norte, em -8.6, de outra pessoa. */
    private function track(float $from = 41.0, string $visibility = 'public'): Track
    {
        return Track::factory()->along(array_map(
            fn (int $k) => [-8.6, $from + $k * 0.001, 100.0],
            range(0, 100),
        ))->create(['name' => 'Geira', 'distance_m' => 11119.5, 'visibility' => $visibility]);
    }

    private function poi(string $name, float $lat, string $category = 'cafe'): Poi
    {
        return Poi::factory()->at($lat, -8.601)->create([
            'name' => $name,
            'poi_category_id' => PoiCategory::query()->where('slug', $category)->sole()->id,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function add(Track $track, array $data): void
    {
        $this->post(route('tracks.places.store', $track), ['kind' => 'visit', ...$data])->assertSessionHasNoErrors();
    }

    public function test_places_are_added_to_a_track_and_listed_in_order_only_for_who_added_them(): void
    {
        $track = $this->track();
        $poi = $this->poi('Café', 41.05);

        $this->add($track, ['name' => 'S. Sebastião', 'lat' => 41.08, 'lon' => -8.61]);
        $this->add($track, ['kind' => 'eat', 'poi_id' => $poi->id]);
        $this->add($track, ['kind' => 'eat', 'poi_id' => $poi->id]); // outra vez não duplica

        $this->get(route('tracks.show', $track))->assertInertia(fn (Assert $page) => $page
            ->has('places', 2)
            ->where('places.0.name', 'Café')
            ->where('places.0.poi.category', 'Café / bar')
            ->where('places.0.at_m', fn ($m) => abs($m - 5560) < 10)
            ->where('places.1.name', 'S. Sebastião')
            ->where('places.1.away_m', fn ($m) => abs($m - 838) < 5));

        $this->actingAs($track->user)->get(route('tracks.show', $track))->assertInertia(fn (Assert $page) => $page->has('places', 0));
        $this->delete(route('tracks.places.destroy', [$track, TrackPlace::query()->firstOrFail()]))->assertNotFound();

        $this->actingAs($this->user)->delete(route('tracks.places.destroy', [$track, TrackPlace::query()->firstOrFail()]))->assertRedirect();
        $this->assertSame(1, TrackPlace::query()->count());
    }

    public function test_a_place_needs_a_location_and_a_track_one_can_see(): void
    {
        $this->post(route('tracks.places.store', $this->track()), ['kind' => 'visit', 'name' => 'Sem local'])
            ->assertSessionHasErrors(['lat' => 'Marca o local no mapa.']);

        $private = $this->track(visibility: 'private');
        $this->post(route('tracks.places.store', $private), ['kind' => 'visit', 'name' => 'X', 'lat' => 41, 'lon' => -8])->assertForbidden();
        $this->getJson(route('tracks.places.nearby', $private))->assertForbidden();
        $this->postJson(route('tracks.places.search', $private))->assertForbidden();
    }

    public function test_the_places_go_in_the_device_files_of_who_added_them(): void
    {
        $track = $this->track();
        $this->add($track, ['name' => 'S. Sebastião', 'lat' => 41.05, 'lon' => -8.601]);

        $gpx = $this->get("/tracks/{$track->id}/percurso.gpx")->getContent();
        $this->assertStringContainsString('<name>S. Sebastião</name>', $gpx);
        $this->assertStringContainsString('lat="41.0500000" lon="-8.6010000"', $gpx);
        $this->assertStringContainsString('S. Sebastião', $this->get("/tracks/{$track->id}/percurso.fit")->getContent());

        $this->actingAs($track->user);
        $this->assertStringNotContainsString('<wpt', $this->get("/tracks/{$track->id}/percurso.gpx")->getContent());
    }

    public function test_the_places_follow_the_track_into_a_route(): void
    {
        [$one, $two] = [$this->track(), $this->track(41.1)];
        $this->add($one, ['name' => 'No primeiro', 'lat' => 41.05, 'lon' => -8.6]);
        $this->add($two, ['name' => 'No segundo', 'lat' => 41.15, 'lon' => -8.6]);
        $this->actingAs($one->user);
        $this->add($one, ['name' => 'De outra pessoa', 'lat' => 41.05, 'lon' => -8.6]);
        $this->actingAs($this->user);

        $this->post(route('itineraries.store'), [
            'name' => 'Rota', 'activity_type' => 'mtb', 'visibility' => 'private', 'tracks' => [$one->id, $two->id],
        ])->assertSessionHasNoErrors();

        $itinerary = Itinerary::query()->sole();
        $legs = $itinerary->legs()->pluck('id')->all();
        $this->assertSame(
            [['No primeiro', $legs[0]], ['No segundo', $legs[1]]],
            ItineraryStop::query()->orderBy('id')->get()->map(fn (ItineraryStop $s) => [$s->name, $s->itinerary_track_id])->all(),
        );

        // Como variante, vai para o dia que passa mais perto.
        $this->post(route('itineraries.legs.store', $itinerary), [
            'track_id' => $two->id, 'kind' => ItineraryTrack::KIND_OPTIONAL, 'alternative_to_id' => $legs[1],
        ])->assertSessionHasNoErrors();
        $this->assertSame($legs[1], ItineraryStop::query()->latest('id')->firstOrFail()->itinerary_track_id);
    }

    public function test_splitting_a_track_puts_each_place_on_its_day(): void
    {
        $track = $this->track();
        $this->add($track, ['name' => 'Cedo', 'lat' => 41.02, 'lon' => -8.601]);
        $this->add($track, ['name' => 'Tarde', 'lat' => 41.09, 'lon' => -8.601]);

        $this->post(route('tracks.split.store', $track), [
            'name' => 'Dois dias', 'activity_type' => 'mtb', 'visibility' => 'private',
            'start_name' => 'A', 'end_name' => 'C', 'cuts' => [['distance_m' => 5500, 'name' => 'B']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([['Cedo', 1], ['Tarde', 2]], ItineraryStop::query()->with('leg')->orderBy('id')->get()
            ->map(fn (ItineraryStop $s) => [$s->name, $s->leg?->day])->all());
    }

    public function test_a_place_added_to_a_route_without_a_day_goes_to_the_nearest_one(): void
    {
        $itinerary = Itinerary::factory()->create(['user_id' => $this->user->id]);
        $itinerary->addLeg($this->track());
        $second = $itinerary->addLeg($this->track(41.1));
        $url = route('itineraries.stops.store', $itinerary);

        $this->post($url, ['leg_id' => null, 'kind' => 'visit', 'name' => 'Capela', 'lat' => 41.17, 'lon' => -8.61])->assertSessionHasNoErrors();
        $this->post($url, ['leg_id' => null, 'kind' => 'visit', 'name' => 'Muito longe', 'lat' => 42.5, 'lon' => -8.6])->assertSessionHasNoErrors();

        $this->assertSame([$second->id, null], ItineraryStop::query()->orderBy('id')->pluck('itinerary_track_id')->all());
    }

    public function test_what_is_missing_comes_from_openstreetmap_once(): void
    {
        $track = $this->track();
        $this->poi('Café do james', 41.05);
        Http::fake([
            'overpass.private.coffee/*' => Http::response('Too many requests', 429),
            'overpass-api.de/*' => Http::response(<<<'XML'
                <osm version="0.6">
                  <node id="1" lat="41.02" lon="-8.605"><tag k="amenity" v="drinking_water"/></node>
                  <node id="2" lat="41.03" lon="-8.55"><tag k="amenity" v="cafe"/><tag k="name" v="Longe"/></node>
                </osm>
                XML),
        ]);

        $this->getJson(route('tracks.places.nearby', $track))->assertOk()->assertJsonCount(1, 'places')->assertJsonPath('complete', false);

        $this->postJson(route('tracks.places.search', $track))->assertOk()
            ->assertJsonPath('places.0.name', 'Fonte')
            ->assertJsonPath('places.1.name', 'Café do james')
            ->assertJsonCount(2, 'places')
            ->assertJsonPath('complete', true);
        Http::assertSent(fn (Request $r) => substr_count((string) $r['data'], 'drinking_water') === 2); // duas caixas de ~5 km

        $this->postJson(route('tracks.places.search', $track))->assertOk();
        Http::assertSentCount(2);
    }

    public function test_a_failed_search_can_be_tried_again(): void
    {
        $itinerary = Itinerary::factory()->create(['user_id' => $this->user->id]);
        $leg = $itinerary->addLeg($this->track());
        $up = false;
        Http::fake(function () use (&$up) {
            return $up ? Http::response('<osm version="0.6"/>') : Http::failedConnection();
        });

        $this->postJson(route('itineraries.legs.places.search', [$itinerary, $leg->id]))->assertStatus(503);
        $this->getJson(route('itineraries.legs.places.nearby', [$itinerary, $leg->id]))->assertJsonPath('complete', false);

        // Fica à espera, e o agendador repete-o quando o serviço voltar.
        $this->artisan('james:pois-trilhos')->expectsOutputToContain('Ainda sem resposta: 1')->assertSuccessful();
        $up = true;
        $this->artisan('james:pois-trilhos')->expectsOutputToContain('sítios novos: 1')->assertSuccessful();
        $this->artisan('james:pois-trilhos')->expectsOutputToContain('sítios novos: 0. Ainda sem resposta: 0')->assertSuccessful();
        $this->postJson(route('itineraries.legs.places.search', [$itinerary, $leg->id]))->assertOk()->assertJsonPath('complete', true);

        $this->actingAs(User::factory()->create())->getJson(route('itineraries.legs.places.nearby', [$itinerary, $leg->id]))->assertForbidden();
    }
}
