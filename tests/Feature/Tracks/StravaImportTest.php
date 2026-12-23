<?php

namespace Tests\Feature\Tracks;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Models\ItineraryEntry;
use App\Models\Track;
use App\Models\User;
use App\Strava\StravaSport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\Unit\Tracks\TcxParserTest;

class StravaImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_guests_cannot_import(): void
    {
        $this->get(route('tracks.strava'))->assertRedirect(route('login'));
        $this->postJson(route('tracks.strava.store'))->assertUnauthorized();
    }

    public function test_the_page_opens(): void
    {
        $this->actingAs(User::factory()->create())->get(route('tracks.strava'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tracks/strava'));
    }

    public function test_an_activity_is_imported_as_private_and_stays_out_of_the_feed(): void
    {
        $user = User::factory()->create();

        $this->import($user)->assertCreated()->assertJson(['status' => 'created']);

        $track = Track::sole();
        $this->assertSame('Volta de domingo', $track->name);
        $this->assertSame('Com lama.', $track->description);
        $this->assertSame(ActivityType::Gravel, $track->activity_type);
        $this->assertSame(Visibility::Private, $track->visibility);
        $this->assertSame('gpx', $track->source_format);
        // Fica guardado o ficheiro já descomprimido.
        $this->assertStringContainsString('<gpx', Storage::disk('local')->get($track->source_path));
        $this->assertDatabaseCount('itinerary_entries', 0);
    }

    public function test_importing_again_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $this->import($user);

        $this->import($user)->assertOk()->assertJson(['status' => 'duplicate', 'id' => Track::sole()->id]);
        $this->assertDatabaseCount('tracks', 1);

        // Outra atividade, ou a mesma noutra conta, entra.
        $this->import($user, ['activity_id' => '43'])->assertCreated();
        $this->import(User::factory()->create())->assertCreated();
    }

    public function test_activities_without_gps_are_skipped(): void
    {
        $tcx = TcxParserTest::tcx('<Trackpoint><Time>2016-05-01T07:00:00Z</Time></Trackpoint>');

        $this->import(User::factory()->create(), [
            'file' => UploadedFile::fake()->createWithContent('42.tcx.gz', gzencode($tcx)),
        ])->assertOk()->assertJson(['status' => 'skipped']);

        $this->assertDatabaseCount('tracks', 0);
    }

    public function test_a_compressed_file_that_is_too_big_when_opened_is_skipped(): void
    {
        config(['james.max_upload_kb' => 10]);

        $this->import(User::factory()->create(), [
            'file' => UploadedFile::fake()->createWithContent('42.gpx.gz', gzencode('<gpx>'.str_repeat(' ', 100_000).'</gpx>')),
        ])->assertOk()->assertJson(['status' => 'skipped']);
    }

    public function test_the_owner_publishes_a_track_and_it_enters_the_feed_once(): void
    {
        $user = User::factory()->create();
        $this->import($user);
        $track = Track::sole();

        $this->actingAs(User::factory()->create())
            ->patch(route('tracks.update', $track), ['visibility' => 'public'])
            ->assertForbidden();

        $this->actingAs($user);
        foreach (['public', 'private', 'public'] as $visibility) {
            $this->patch(route('tracks.update', $track), ['visibility' => $visibility])->assertRedirect();
            $this->assertSame($visibility, $track->refresh()->visibility->value);
        }

        $this->assertSame($track->id, ItineraryEntry::sole()->track_id);
        $this->patch(route('tracks.update', $track), ['visibility' => 'x'])->assertSessionHasErrors('visibility');
    }

    public function test_strava_sports_are_translated(): void
    {
        $this->assertSame(ActivityType::Mtb, StravaSport::toActivityType('Mountain Bike Ride'));
        $this->assertSame(ActivityType::Mtb, StravaSport::toActivityType('MountainBikeRide'));
        $this->assertSame(ActivityType::Road, StravaSport::toActivityType('Ride'));
        $this->assertSame(ActivityType::Running, StravaSport::toActivityType('Trail Run'));
        $this->assertSame(ActivityType::Hiking, StravaSport::toActivityType('Hike'));
        $this->assertSame(ActivityType::Other, StravaSport::toActivityType('Kayaking'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function import(User $user, array $data = []): TestResponse
    {
        return $this->actingAs($user)->postJson(route('tracks.strava.store'), [
            'activity_id' => '42',
            'name' => 'Volta de domingo',
            'description' => 'Com lama.',
            'sport' => 'Gravel Ride',
            'file' => UploadedFile::fake()->createWithContent(
                '42.gpx.gz',
                gzencode(file_get_contents(base_path('tests/Fixtures/porto-vilarinho.gpx'))),
            ),
            ...$data,
        ]);
    }
}
