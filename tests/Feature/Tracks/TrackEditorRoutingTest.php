<?php

namespace Tests\Feature\Tracks;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use App\Routing\BRouter;
use App\Routing\RoutingException;
use App\Terrain\ElevationProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrackEditorRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function withBRouter(): void
    {
        config(['services.brouter.url' => 'http://brouter.test:17777']);
        $this->app->forgetInstance(BRouter::class);
    }

    private function fakeRoute(): void
    {
        Http::fake([
            'brouter.test:17777/brouter*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'LineString', 'coordinates' => [
                        [-8.6, 41.0, 100.0],
                        [-8.601, 41.005, 110.0],
                        [-8.6, 41.01, 120.0],
                    ]],
                ]],
            ]),
        ]);
    }

    public function test_the_editor_says_whether_snapping_is_available(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('tracks.editor'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('routing.available', false)
                ->where('routing.profile', 'trekking')
                ->has('routing.profiles', 4));

        $this->withBRouter();
        $itinerary = Itinerary::factory()->for($user)->create(['activity_type' => 'pilgrimage']);

        $this->actingAs($user)->get(route('tracks.editor', ['rota' => $itinerary->slug]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('routing.available', true)
                ->where('routing.profile', 'hiking-mountain'));
    }

    public function test_it_snaps_a_drawn_leg_to_the_paths(): void
    {
        $this->withBRouter();
        $this->fakeRoute();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('tracks.editor.snap', [
            'from' => '-8.6,41.0',
            'to' => '-8.6,41.01',
            'profile' => 'hiking-mountain',
        ]))->assertOk();

        $this->assertEquals([-8.601, 41.005, 110], $response->json('coordinates.1'));
        $this->assertCount(3, $response->json('coordinates'));
        $this->assertEqualsWithDelta(1124, $response->json('distance_m'), 5);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'lonlats=-8.6%2C41%7C-8.6%2C41.01')
            && $r['profile'] === 'hiking-mountain'
            && $r['format'] === 'geojson');
    }

    public function test_snapping_errors_are_explained(): void
    {
        $user = User::factory()->create();
        $params = ['from' => '-8.6,41.0', 'to' => '-8.6,41.01', 'profile' => 'trekking'];

        // Sem BRouter configurado.
        $this->actingAs($user)->getJson(route('tracks.editor.snap', $params))
            ->assertStatus(422)
            ->assertJsonPath('message', 'O encaixe nos caminhos não está configurado.');

        $this->withBRouter();
        Http::fake(['brouter.test:17777/*' => Http::response('from-position not mapped in existing datafile', 400)]);

        $this->actingAs($user)->getJson(route('tracks.editor.snap', $params))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Não há caminhos conhecidos perto desse ponto.');

        $this->actingAs($user)->getJson(route('tracks.editor.snap', [...$params, 'profile' => 'car-fast']))
            ->assertJsonValidationErrors('profile');
    }

    public function test_the_router_rejects_bad_input(): void
    {
        $router = new BRouter('http://brouter.test:17777');

        $this->expectException(RoutingException::class);
        $router->route([[-8.6, 41.0]]);
    }

    public function test_drawn_points_get_their_elevation_from_the_terrain_model(): void
    {
        Storage::fake('local');
        // Terreno inclinado: sobe 1 m por cada 0,0001° de latitude.
        $this->app->instance(ElevationProvider::class, new class implements ElevationProvider
        {
            public function elevations(array $points): array
            {
                return array_map(fn (array $p) => round(($p[1] - 41.0) * 10000, 1), $points);
            }
        });
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('tracks.editor.store'), [
            'name' => 'Reta a subir',
            'activity_type' => 'hiking',
            'visibility' => 'public',
            'segments' => [['kind' => 'drawn', 'points' => [[-8.6, 41.0], [-8.6, 41.01]]]],
        ])->assertSessionHasNoErrors();

        $track = Track::query()->where('name', 'Reta a subir')->sole();

        // 1,1 km em reta ganha pontos a cada 25 m ou menos.
        $this->assertSame(46, $track->points_count);
        $this->assertEqualsWithDelta(100.0, $track->elevation_gain_m, 3);
        $this->assertEqualsWithDelta(0.0, $track->elevation_loss_m, 0.1);
        $this->assertSame(46, $track->segments()->sole()->points_count);
    }

    public function test_the_preview_gets_the_elevation_of_a_straight_leg(): void
    {
        $this->app->instance(ElevationProvider::class, new class implements ElevationProvider
        {
            public function elevations(array $points): array
            {
                return array_map(fn (array $p) => round(($p[1] - 41.0) * 10000, 1), $points);
            }
        });
        $user = User::factory()->create();

        // ~111 m para norte: um ponto a cada 25 m no máximo.
        $response = $this->actingAs($user)
            ->getJson(route('tracks.editor.elevation', ['from' => '-8.6,41.0', 'to' => '-8.6,41.001']))
            ->assertOk();

        $coordinates = $response->json('coordinates');
        $this->assertCount(6, $coordinates);
        $this->assertEquals([-8.6, 41.0, 0], $coordinates[0]);
        $this->assertEquals([-8.6, 41.001, 10], $coordinates[5]);

        $this->actingAs($user)
            ->getJson(route('tracks.editor.elevation', ['from' => '-8.6,41.0', 'to' => '-8.6,42.0']))
            ->assertOk()
            ->assertJsonPath('coordinates', null);
        $this->actingAs($user)
            ->getJson(route('tracks.editor.elevation', ['from' => 'x', 'to' => '-8.6,42.0']))
            ->assertUnprocessable();
    }

    public function test_the_preview_has_no_elevation_without_a_terrain_model(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('tracks.editor.elevation', ['from' => '-8.6,41.0', 'to' => '-8.6,41.001']))
            ->assertOk()
            ->assertJsonPath('coordinates', null);
    }
}
