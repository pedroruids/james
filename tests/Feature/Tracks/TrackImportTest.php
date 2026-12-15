<?php

namespace Tests\Feature\Tracks;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FitFileBuilder;
use Tests\TestCase;

class TrackImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_guests_cannot_upload_tracks(): void
    {
        $this->get(route('tracks.create'))->assertRedirect(route('login'));
        $this->post(route('tracks.store'))->assertRedirect(route('login'));
    }

    public function test_a_gpx_file_is_imported_with_geometry_and_statistics(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('tracks.store'), [
            'file' => $this->gpxUpload(),
            'activity_type' => 'pilgrimage',
            'visibility' => 'public',
        ]);

        $track = Track::sole();
        $response->assertRedirect(route('tracks.show', $track));

        $this->assertSame('Caminho Português: Porto → Vilarinho', $track->name);
        $this->assertSame($user->id, $track->user_id);
        $this->assertSame('gpx', $track->source_format);
        $this->assertSame(7, $track->points_count);
        $this->assertEqualsWithDelta(17300, $track->distance_m, 600);
        $this->assertSame(14400, $track->duration_s);
        $this->assertSame(65.0, $track->min_elevation_m);
        $this->assertSame(120.0, $track->max_elevation_m);
        Storage::disk('local')->assertExists($track->source_path);

        $geometry = Track::query()->withGeoJson()->find($track->id)->geoJsonGeometry();
        $this->assertSame('LineString', $geometry['type']);
        $this->assertCount(7, $geometry['coordinates']);
        $this->assertEquals([-8.6113, 41.1429, 78], $geometry['coordinates'][0]);
    }

    public function test_a_fit_file_is_imported(): void
    {
        $user = User::factory()->create();

        $fit = (new FitFileBuilder)
            ->recordDefinition()
            ->record(41.1429, -8.6113, 78, 1777618800)
            ->record(41.1530, -8.6180, 95, 1777620000)
            ->build();

        $this->actingAs($user)->post(route('tracks.store'), [
            'file' => UploadedFile::fake()->createWithContent('treino.fit', $fit),
            'name' => 'Treino de manhã',
            'activity_type' => 'gravel',
            'visibility' => 'private',
        ])->assertSessionHasNoErrors();

        $track = Track::sole();
        $this->assertSame('Treino de manhã', $track->name);
        $this->assertSame('fit', $track->source_format);
        $this->assertSame(1200, $track->duration_s);
    }

    public function test_unsupported_files_are_rejected_with_a_message(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('tracks.create'))
            ->post(route('tracks.store'), [
                'file' => UploadedFile::fake()->createWithContent('foto.gpx', 'não sou um trilho'),
                'activity_type' => 'hiking',
                'visibility' => 'public',
            ])
            ->assertRedirect(route('tracks.create'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('tracks', 0);
    }

    public function test_public_tracks_can_be_viewed_by_guests(): void
    {
        $track = Track::factory()->create();

        $this->get(route('tracks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tracks/index')
                ->has('tracks.data', 1)
            );

        $this->get(route('tracks.show', $track))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tracks/show')
                ->where('track.id', $track->id)
                ->where('track.geometry.type', 'LineString')
                ->where('canDelete', false)
            );
    }

    public function test_private_tracks_are_only_visible_to_their_owner(): void
    {
        $track = Track::factory()->private()->create();

        $this->get(route('tracks.show', $track))->assertForbidden();
        $this->get(route('tracks.index'))
            ->assertInertia(fn (Assert $page) => $page->has('tracks.data', 0));

        $this->actingAs(User::factory()->create())->get(route('tracks.show', $track))->assertForbidden();

        $this->actingAs($track->user)->get(route('tracks.show', $track))->assertOk();
        $this->get(route('tracks.index'))
            ->assertInertia(fn (Assert $page) => $page->has('tracks.data', 1));
    }

    public function test_owners_can_delete_their_tracks(): void
    {
        $track = Track::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('tracks.destroy', $track))
            ->assertForbidden();

        $this->actingAs($track->user)
            ->delete(route('tracks.destroy', $track))
            ->assertRedirect(route('tracks.index'));

        $this->assertModelMissing($track);
    }

    private function gpxUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'porto-vilarinho.gpx',
            file_get_contents(base_path('tests/Fixtures/porto-vilarinho.gpx')),
        );
    }
}
