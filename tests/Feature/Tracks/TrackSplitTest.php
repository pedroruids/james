<?php

namespace Tests\Feature\Tracks;

use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrackSplitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('james.tracks_disk'));
    }

    /**
     * ~50 km para norte e ~42 km para leste, com um ponto a cada ~500 m.
     *
     * @return list<array{0: float, 1: float, 2: float}>
     */
    private function line(): array
    {
        $line = [];
        for ($i = 0; $i <= 100; $i++) {
            $line[] = [-8.6, 41 + $i * 0.0045, 100.0 + $i];
        }
        for ($i = 1; $i <= 100; $i++) {
            $line[] = [-8.6 + $i * 0.005, 41.45, 200.0];
        }

        return $line;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function track(array $state = []): Track
    {
        return Track::factory()->along($this->line())->create([
            'name' => 'Porto → Chaves', 'distance_m' => 91700, 'elevation_gain_m' => 100, ...$state,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Travessia',
            'activity_type' => 'hiking',
            'visibility' => 'private',
            'starts_on' => '2027-05-01',
            'start_name' => 'Porto',
            'end_name' => 'Chaves',
            'cuts' => [
                ['distance_m' => 30000, 'name' => 'Vila'],
                ['distance_m' => 70000, 'name' => 'Serra'],
            ],
            ...$overrides,
        ];
    }

    public function test_an_upload_can_go_straight_to_the_split_page(): void
    {
        $points = implode('', array_map(
            fn (array $c) => sprintf('<trkpt lat="%F" lon="%F"><ele>%F</ele></trkpt>', $c[1], $c[0], $c[2]),
            $this->line(),
        ));
        $file = UploadedFile::fake()->createWithContent(
            'grande.gpx',
            '<?xml version="1.0"?><gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$points.'</trkseg></trk></gpx>',
        );

        $response = $this->actingAs(User::factory()->create())->post(route('tracks.store'), [
            'file' => $file, 'activity_type' => 'gravel', 'visibility' => 'private', 'split' => '1',
        ]);

        $track = Track::sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('tracks.split', $track));
        $this->assertEqualsWithDelta(91700, $track->distance_m, 500);
    }

    public function test_the_page_suggests_stages_for_the_activity_and_for_the_chosen_mode_and_days(): void
    {
        $track = $this->track();
        $this->actingAs($track->user);

        $this->get(route('tracks.split', $track))->assertInertia(fn (Assert $page) => $page
            ->component('tracks/split')
            ->where('plan.mode', 'foot')
            ->where('plan.days', 4)
            ->has('plan.cuts', 3)
            ->where('defaults.start_name', 'Porto')
            ->where('defaults.end_name', 'Chaves')
            ->has('track.samples', 201));

        $this->get(route('tracks.split', [$track, 'modo' => 'bicicleta']))->assertInertia(fn (Assert $page) => $page
            ->where('plan.mode', 'bike')
            ->where('plan.days', 2));

        $this->get(route('tracks.split', [$track, 'modo' => 'pe', 'dias' => 6]))
            ->assertInertia(fn (Assert $page) => $page->has('plan.cuts', 5));
    }

    public function test_only_approved_lodgings_near_the_track_are_suggested(): void
    {
        $track = $this->track();
        // A 46 km, a menos de 100 m do trilho: perto do meio (2 dias).
        Poi::factory()->at(41.4137, -8.601)->create(['name' => 'Albergue da Serra']);
        Poi::factory()->at(41.4137, -8.55)->create(['name' => 'Longe do trilho']);
        Poi::factory()->pending()->at(41.4137, -8.601)->create(['name' => 'Por aprovar']);

        $this->actingAs($track->user)
            ->get(route('tracks.split', [$track, 'dias' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('lodgings', 1)
                ->where('lodgings.0.name', 'Albergue da Serra')
                ->where('lodgings.0.distance_m', fn ($m) => abs($m - 46000) < 100)
                ->where('plan.cuts.0.name', 'Albergue da Serra'));
    }

    public function test_the_track_becomes_a_route_with_one_track_per_day(): void
    {
        $track = $this->track();

        $response = $this->actingAs($track->user)
            ->post(route('tracks.split.store', $track), $this->payload())
            ->assertSessionHasNoErrors();

        $itinerary = Itinerary::sole();
        $response->assertRedirect(route('itineraries.edit', $itinerary));
        $this->assertSame($track->user_id, $itinerary->user_id);
        $this->assertSame('2027-05-01', $itinerary->starts_on?->toDateString());

        $legs = $itinerary->legs()->with('track.segments')->get();
        $this->assertSame([1, 2, 3], $legs->pluck('day')->all());
        $this->assertSame(['Porto → Vila', 'Vila → Serra', 'Serra → Chaves'], $legs->pluck('name')->all());

        // As distâncias batem certo em metros, também no troço para leste.
        $this->assertEqualsWithDelta(30000, $legs[0]->track->distance_m, 5);
        $this->assertEqualsWithDelta(40000, $legs[1]->track->distance_m, 5);
        $this->assertEqualsWithDelta($track->distance_m, $legs->sum('track.distance_m'), 200);

        foreach ($legs as $leg) {
            $this->assertSame($track->id, $leg->track->segments->sole()->source_track_id);
            $this->assertSame('private', $leg->track->visibility->value);
        }
        $this->assertTrue($track->fresh()->exists);
    }

    public function test_a_route_shared_by_link_gets_private_tracks(): void
    {
        $track = $this->track();

        $this->actingAs($track->user)
            ->post(route('tracks.split.store', $track), $this->payload(['visibility' => 'unlisted']))
            ->assertSessionHasNoErrors();

        $itinerary = Itinerary::sole();
        $this->assertSame('private', $itinerary->legs()->first()->track->visibility->value);

        // Unir etapas numa rota por link também tem de funcionar.
        $this->post(route('itineraries.legs.merge', [$itinerary, $itinerary->legs()->first()]))
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $itinerary->legs()->get());
    }

    public function test_a_track_without_elevation_gives_stages_without_elevation(): void
    {
        $flat = array_map(fn (array $c) => [$c[0], $c[1], 0.0], $this->line());
        $track = Track::factory()->along($flat)->create(['distance_m' => 91700, 'elevation_gain_m' => null]);

        $this->actingAs($track->user)
            ->post(route('tracks.split.store', $track), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertNull(Itinerary::sole()->legs()->first()->track->elevation_gain_m);
    }

    public function test_stages_must_be_in_order_and_not_too_short(): void
    {
        $track = $this->track();
        $this->actingAs($track->user);

        foreach ([[30000, 30100], [40000, 20000], [30000, 91600]] as $distances) {
            $cuts = array_map(fn (int $m) => ['distance_m' => $m, 'name' => 'X'], $distances);
            $this->post(route('tracks.split.store', $track), $this->payload(['cuts' => $cuts]))
                ->assertSessionHasErrors('cuts');
        }

        $this->assertDatabaseCount('itineraries', 0);
        $this->assertDatabaseCount('tracks', 1);
    }

    public function test_a_public_track_from_someone_else_can_be_split_but_a_private_one_cannot(): void
    {
        $user = User::factory()->create();
        $public = $this->track();
        $private = $this->track(['visibility' => 'private']);

        $this->get(route('tracks.split', $public))->assertRedirect(route('login'));

        $this->actingAs($user);
        $this->get(route('tracks.split', $public))->assertInertia(fn (Assert $page) => $page
            ->where('defaults.visibility', 'private')
            ->where('track.author', $public->user->name));
        $this->post(route('tracks.split.store', $public), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame($user->id, Itinerary::sole()->legs()->first()->track->user_id);

        $this->get(route('tracks.split', $private))->assertForbidden();
        $this->post(route('tracks.split.store', $private), $this->payload())->assertForbidden();
    }

    public function test_a_short_track_is_not_split(): void
    {
        $track = Track::factory()->create();

        $this->actingAs($track->user)
            ->get(route('tracks.split', $track))
            ->assertRedirect(route('tracks.show', $track));
    }

    public function test_the_electric_bike_goes_with_the_new_route_unless_it_is_on_foot(): void
    {
        $track = $this->track();
        $ebike = ['battery_wh' => 500, 'assist' => 'tour'];

        $this->actingAs($track->user)
            ->post(route('tracks.split.store', $track), $this->payload(['activity_type' => 'gravel', 'ebike' => $ebike]))
            ->assertSessionHasNoErrors();
        $this->post(route('tracks.split.store', $track), $this->payload(['ebike' => $ebike]))->assertSessionHasNoErrors();

        $this->assertSame([500, null], Itinerary::query()->orderBy('id')->pluck('battery_wh')->all());
        $this->get(route('tracks.split', $track))
            ->assertInertia(fn (Assert $page) => $page->where('lastEbike', $ebike));
    }
}
