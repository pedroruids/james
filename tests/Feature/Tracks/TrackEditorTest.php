<?php

namespace Tests\Feature\Tracks;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\TrackPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrackEditorTest extends TestCase
{
    use RefreshDatabase;

    /** Linha norte-sul de ~2,2 km: 100 m → 200 m → 150 m. */
    private function source(?User $owner = null, bool $private = false): Track
    {
        $factory = Track::factory()->along([
            [-8.6, 41.00, 100.0],
            [-8.6, 41.01, 200.0],
            [-8.6, 41.02, 150.0],
        ]);

        if ($owner) {
            $factory = $factory->for($owner);
        }

        return ($private ? $factory->private() : $factory)->create(['name' => 'Subida ao monte']);
    }

    public function test_the_editor_page_opens_for_a_logged_in_user(): void
    {
        $user = User::factory()->create();
        $this->source($user);

        $this->actingAs($user)->get(route('tracks.editor'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tracks/editor')
                ->where('itinerary', null)
                ->has('initialBbox', 4));

        auth()->logout();
        $this->get(route('tracks.editor'))->assertRedirect(route('login'));
    }

    public function test_it_lists_tracks_in_the_map_box_that_can_be_reused(): void
    {
        $user = User::factory()->create();
        $mine = $this->source($user, private: true);
        $public = $this->source();
        $othersPrivate = $this->source(private: true);

        $response = $this->actingAs($user)
            ->getJson(route('tracks.editor.candidates', ['bbox' => '-8.7,40.9,-8.5,41.1']))
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$mine->id, $public->id], $ids);
        $this->assertNotContains($othersPrivate->id, $ids);
        $this->assertSame('LineString', $response->json('data.0.geometry.type'));
    }

    public function test_it_cuts_a_track_between_two_clicked_points(): void
    {
        $user = User::factory()->create();
        $track = $this->source();

        // Cliques ao lado do trilho (uns 40 m a oeste): ficam presos à linha.
        $response = $this->actingAs($user)->getJson(route('tracks.editor.slice', [
            'track' => $track->id,
            'from' => '-8.6005,41.005',
            'to' => '-8.6005,41.015',
        ]))->assertOk();

        $this->assertEqualsWithDelta(0.25, $response->json('from_fraction'), 0.001);
        $this->assertEqualsWithDelta(0.75, $response->json('to_fraction'), 0.001);
        $this->assertFalse($response->json('reversed'));
        $this->assertEqualsWithDelta(1112, $response->json('distance_m'), 5);

        $coords = $response->json('coordinates');
        $this->assertCount(3, $coords);
        $this->assertEqualsWithDelta(41.005, $coords[0][1], 1e-6);
        $this->assertEqualsWithDelta(150.0, $coords[0][2], 0.1); // altitude interpolada
        $this->assertEqualsWithDelta(200.0, $coords[1][2], 0.1);
    }

    public function test_a_slice_can_go_against_the_direction_of_the_original_track(): void
    {
        $user = User::factory()->create();
        $track = $this->source();

        $response = $this->actingAs($user)->getJson(route('tracks.editor.slice', [
            'track' => $track->id,
            'from' => '-8.6,41.015',
            'to' => '-8.6,41.005',
        ]))->assertOk();

        $this->assertTrue($response->json('reversed'));
        $this->assertEqualsWithDelta(41.015, $response->json('coordinates.0.1'), 1e-6);
        $this->assertEqualsWithDelta(41.005, $response->json('coordinates.2.1'), 1e-6);
    }

    public function test_slices_must_be_on_a_visible_track_and_near_the_line(): void
    {
        $user = User::factory()->create();
        $private = $this->source(private: true);
        $track = $this->source();

        $this->actingAs($user)->getJson(route('tracks.editor.slice', [
            'track' => $private->id, 'from' => '-8.6,41.005', 'to' => '-8.6,41.015',
        ]))->assertUnprocessable()->assertJsonValidationErrors('track');

        $this->getJson(route('tracks.editor.slice', [
            'track' => $track->id, 'from' => '-8.5,41.005', 'to' => '-8.6,41.015',
        ]))->assertUnprocessable()->assertJsonValidationErrors('track');

        $this->getJson(route('tracks.editor.slice', [
            'track' => $track->id, 'from' => 'abc', 'to' => '-8.6,41.015',
        ]))->assertUnprocessable()->assertJsonValidationErrors('from');
    }

    public function test_it_saves_a_track_made_of_drawn_and_reused_segments(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $source = $this->source();

        $response = $this->actingAs($user)->post(route('tracks.editor.store'), [
            'name' => 'Volta ao monte',
            'activity_type' => 'mtb',
            'visibility' => 'public',
            'segments' => [
                ['kind' => 'drawn', 'points' => [[-8.61, 41.0], [-8.6, 41.0]]],
                ['kind' => 'reused', 'track_id' => $source->id, 'from' => [-8.6, 41.0], 'to' => [-8.6, 41.02]],
                ['kind' => 'drawn', 'points' => [[-8.61, 41.02]]],
            ],
        ]);

        $track = Track::query()->where('name', 'Volta ao monte')->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('tracks.show', $track));

        $this->assertSame($user->id, $track->user_id);
        $this->assertSame('gpx', $track->source_format);
        $this->assertSame(5, $track->points_count);
        // 840 m + 2224 m + 840 m, aproximadamente.
        $this->assertEqualsWithDelta(3903, $track->distance_m, 10);
        $this->assertEqualsWithDelta(100.0, $track->elevation_gain_m, 0.1);
        $this->assertEqualsWithDelta(50.0, $track->elevation_loss_m, 0.1);
        Storage::disk('local')->assertExists($track->source_path);
        $this->assertStringContainsString('<name>Volta ao monte</name>', (string) Storage::disk('local')->get($track->source_path));

        $segments = $track->segments()->get();
        $this->assertSame(['drawn', 'reused', 'drawn'], $segments->pluck('kind')->all());
        $this->assertSame($source->id, $segments[1]->source_track_id);
        $this->assertEqualsWithDelta(0.0, $segments[1]->from_fraction, 1e-6);
        $this->assertEqualsWithDelta(1.0, $segments[1]->to_fraction, 1e-6);
        $this->assertNull($segments[0]->source_track_id);
        $this->assertEqualsWithDelta($track->distance_m, $segments->sum('distance_m'), 1);
    }

    public function test_the_track_page_credits_reused_tracks(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['name' => 'Ana']);
        $source = $this->source($author);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('tracks.editor.store'), [
            'name' => 'Com crédito',
            'activity_type' => 'hiking',
            'visibility' => 'public',
            'segments' => [
                ['kind' => 'reused', 'track_id' => $source->id, 'from' => [-8.6, 41.0], 'to' => [-8.6, 41.01]],
            ],
        ])->assertSessionHasNoErrors();

        $track = Track::query()->where('name', 'Com crédito')->sole();

        $this->get(route('tracks.show', $track))
            ->assertInertia(fn (Assert $page) => $page
                ->component('tracks/show')
                ->has('segments', 1)
                ->where('segments.0.kind', 'reused')
                ->where('segments.0.source.name', 'Subida ao monte')
                ->where('segments.0.source.author', 'Ana'));

        // Se o original ficar privado, o crédito deixa de mostrar o nome.
        $source->update(['visibility' => 'private']);
        $this->get(route('tracks.show', $track))
            ->assertInertia(fn (Assert $page) => $page->where('segments.0.source', null));
    }

    public function test_private_tracks_of_others_cannot_be_reused(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $private = $this->source(private: true);

        $this->actingAs($user)->post(route('tracks.editor.store'), [
            'name' => 'Não pode',
            'activity_type' => 'mtb',
            'visibility' => 'public',
            'segments' => [
                ['kind' => 'reused', 'track_id' => $private->id, 'from' => [-8.6, 41.0], 'to' => [-8.6, 41.02]],
            ],
        ])->assertSessionHasErrors('segments');

        $this->assertSame(0, Track::query()->where('name', 'Não pode')->count());
    }

    public function test_drawn_segments_need_valid_coordinates_and_two_points_in_total(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('tracks.editor.store'), [
            'name' => 'X', 'activity_type' => 'mtb', 'visibility' => 'public',
            'segments' => [['kind' => 'drawn', 'points' => [[-200, 41.0], [-8.6, 41.0]]]],
        ])->assertSessionHasErrors('segments.0.points.0.0');

        $this->post(route('tracks.editor.store'), [
            'name' => 'X', 'activity_type' => 'mtb', 'visibility' => 'public',
            'segments' => [['kind' => 'drawn', 'points' => [[-8.6, 41.0]]]],
        ])->assertSessionHasErrors('segments');

        $this->post(route('tracks.editor.store'), [
            'name' => 'X', 'activity_type' => 'mtb', 'visibility' => 'public',
            'segments' => [['kind' => 'reused', 'from' => [-8.6, 41.0]]],
        ])->assertSessionHasErrors(['segments.0.track_id', 'segments.0.to']);
    }

    public function test_a_new_track_can_go_straight_into_an_itinerary(): void
    {
        Storage::fake('local');
        $itinerary = Itinerary::factory()->create();
        $owner = $itinerary->user;

        $this->actingAs($owner)->get(route('tracks.editor', ['rota' => $itinerary->slug, 'tipo' => 'optional']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('itinerary.slug', $itinerary->slug)
                ->where('itinerary.kind', 'optional'));

        $this->post(route('tracks.editor.store'), [
            'name' => 'Variante pela praia',
            'activity_type' => 'pilgrimage',
            'visibility' => 'public',
            'itinerary' => $itinerary->slug,
            'kind' => 'optional',
            'segments' => [['kind' => 'drawn', 'points' => [[-8.7, 41.2], [-8.71, 41.21]]]],
        ])->assertRedirect(route('itineraries.edit', $itinerary));

        $leg = $itinerary->legs()->sole();
        $this->assertSame('optional', $leg->kind);
        $this->assertSame('Variante pela praia', $leg->track->name);

        // Só o dono da rota lhe pode juntar trilhos.
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('tracks.editor', ['rota' => $itinerary->slug]))->assertForbidden();
    }

    public function test_drawn_points_get_elevation_interpolated_from_reused_neighbours(): void
    {
        $points = TrackComposer::fillElevations([
            new TrackPoint(lat: 41.0, lon: -8.6),
            new TrackPoint(lat: 41.01, lon: -8.6, elevation: 100.0),
            new TrackPoint(lat: 41.02, lon: -8.6),
            new TrackPoint(lat: 41.03, lon: -8.6, elevation: 200.0),
            new TrackPoint(lat: 41.04, lon: -8.6),
        ]);

        $this->assertSame([100.0, 100.0, 150.0, 200.0, 200.0], array_map(fn (TrackPoint $p) => $p->elevation, $points));

        $drawnOnly = TrackComposer::fillElevations([new TrackPoint(41.0, -8.6), new TrackPoint(41.01, -8.6)]);
        $this->assertNull($drawnOnly[0]->elevation);
    }
}
