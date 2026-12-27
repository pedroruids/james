<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use App\Tracks\Parsers\GpxParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MyLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('library'))->assertRedirect(route('login'));
    }

    public function test_it_lists_only_my_tracks_with_the_routes_they_are_in(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->private()->create(['name' => 'Trilho do Gerês']);
        Track::factory()->for($user)->create(['name' => 'Volta à Póvoa']);
        Track::factory()->create(['name' => 'Gerês de outra pessoa']);
        $itinerary = Itinerary::factory()->for($user)->create(['name' => 'Fim de semana']);
        $itinerary->addLeg($track);
        // Uma rota de outra pessoa com o mesmo trilho não aparece.
        Itinerary::factory()->private()->create()->addLeg($track);

        $this->actingAs($user)->get(route('library'))->assertInertia(fn (Assert $page) => $page
            ->component('my-library')
            ->where('counts', ['tracks' => 2, 'itineraries' => 1])
            ->where('itineraries', null)
            ->has('tracks.data', 2)
            ->where('tracks.data.0.itineraries', []));

        $this->get(route('library', ['q' => 'geres']))->assertInertia(fn (Assert $page) => $page
            ->has('tracks.data', 1)
            ->where('tracks.data.0.name', 'Trilho do Gerês')
            ->where('tracks.data.0.itineraries', [['slug' => $itinerary->slug, 'name' => 'Fim de semana']]));
    }

    public function test_it_lists_my_routes_and_the_ones_shared_with_me(): void
    {
        $user = User::factory()->create();
        $mine = Itinerary::factory()->for($user)->create(['name' => 'A minha']);
        $mine->addLeg(Track::factory()->for($user)->create());
        $shared = Itinerary::factory()->private()->create(['name' => 'A partilhada']);
        $shared->addLeg(Track::factory()->private()->create());
        $shared->addMember($user, MemberRole::Viewer);
        Itinerary::factory()->create(['name' => 'Pública de outra pessoa']);

        $this->actingAs($user)->get(route('library', ['ver' => 'rotas']))->assertInertia(fn (Assert $page) => $page
            ->where('counts.itineraries', 2)
            ->where('tracks', null)
            ->has('itineraries.data', 2)
            ->where('itineraries.data.0.name', 'A partilhada')
            ->where('itineraries.data.0.mine', false)
            ->where('itineraries.data.0.can_plan', false)
            // O trilho é privado de outra pessoa: não se descarrega sozinho.
            ->where('itineraries.data.0.legs.0.track_id', null)
            ->where('itineraries.data.1.mine', true)
            ->where('itineraries.data.1.can_plan', true)
            ->where('itineraries.data.1.legs.0.label', 'Dia 1')
            ->whereNot('itineraries.data.1.legs.0.track_id', null));
    }

    public function test_long_lists_are_split_into_pages(): void
    {
        $user = User::factory()->create();
        Track::factory()->for($user)->count(31)->create(['name' => 'Volta']);

        $next = null;
        $this->actingAs($user)->get(route('library', ['q' => 'volta']))->assertInertia(function (Assert $page) use (&$next) {
            $page->has('tracks.data', 30)->where('tracks.prev', null);
            $next = $page->toArray()['props']['tracks']['next'];
        });

        $this->get($next)->assertInertia(fn (Assert $page) => $page->has('tracks.data', 1)->where('tracks.next', null));
    }

    public function test_a_recorded_activity_downloads_as_gpx(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->private()
            ->along([[-8.6, 41.7, 100], [-8.5, 41.8, 120]])
            ->create(['name' => 'Volta gravada', 'source_format' => 'fit', 'max_elevation_m' => 120]);

        $this->get(route('tracks.gpx', $track))->assertForbidden();

        $response = $this->actingAs($user)->get(route('tracks.gpx', $track))
            ->assertOk()
            ->assertDownload('volta-gravada.gpx');
        $parsed = (new GpxParser)->parse((string) $response->getContent());

        $this->assertSame('Volta gravada', $parsed->name);
        $this->assertCount(2, $parsed->points);
        $this->assertSame(120.0, $parsed->points[1]->elevation);
    }

    public function test_a_track_without_altitude_does_not_get_a_false_zero(): void
    {
        $track = Track::factory()->along([[-8.6, 41.7, 0], [-8.5, 41.8, 0]])
            ->create(['source_format' => 'tcx', 'max_elevation_m' => null]);

        $this->assertStringNotContainsString('<ele>', (string) $this->get(route('tracks.gpx', $track))->getContent());
    }

    public function test_an_uploaded_gpx_downloads_as_it_came(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('tracks/factory.gpx', '<gpx>original</gpx>');
        $track = Track::factory()->create(['name' => 'Serra']);

        $response = $this->get(route('tracks.gpx', $track))->assertDownload('serra.gpx');
        $this->assertSame('<gpx>original</gpx>', $response->streamedContent());
    }
}
