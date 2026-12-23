<?php

namespace Tests\Feature\Api;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_recording_is_saved_once_even_if_sent_twice(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $ref = (string) Str::uuid();

        $id = $this->upload($ref)->assertCreated()->json('data.id');
        $this->upload($ref)->assertOk()->assertJsonPath('data.id', $id);

        $track = Track::sole();
        $this->assertSame($user->id, $track->user_id);
        $this->assertSame('Porto a Vilarinho', $track->name);
        $this->assertSame($track->id, ItineraryEntry::sole()->track_id);

        // Outra pessoa pode ter, por acaso, a mesma referência.
        Sanctum::actingAs(User::factory()->create());
        $this->upload($ref)->assertCreated();
        $this->assertSame(2, Track::query()->count());
    }

    public function test_a_broken_file_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->upload((string) Str::uuid(), 'isto não é um GPX')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(0, ItineraryEntry::query()->count());
    }

    public function test_writing_and_the_feed_need_a_token(): void
    {
        $this->upload((string) Str::uuid())->assertUnauthorized();
        $this->getJson('/api/feed')->assertUnauthorized();
        $this->getJson('/api/notifications')->assertUnauthorized();
    }

    public function test_tracks_are_searched_filtered_and_sorted(): void
    {
        Track::factory()->create(['name' => 'Volta à Freita', 'activity_type' => 'mtb', 'distance_m' => 50000]);
        Track::factory()->create(['name' => 'Freita curta', 'activity_type' => 'gravel', 'distance_m' => 9000]);
        Track::factory()->create(['name' => '100% estrada', 'activity_type' => 'road', 'distance_m' => 20000]);

        $this->getJson('/api/tracks?q=freita&sort=shortest')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Freita curta');
        $this->getJson('/api/tracks?activity=mtb,road')->assertJsonCount(2, 'data');
        $this->getJson('/api/tracks?q=%25')->assertJsonCount(1, 'data');
    }

    public function test_itineraries_lists_only_what_the_user_may_see(): void
    {
        $user = User::factory()->create();
        Itinerary::factory()->create(['name' => 'Caminho Português']);
        Itinerary::factory()->private()->create();
        $mine = Itinerary::factory()->private()->for($user)->create();

        $this->getJson('/api/itineraries')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/itineraries?mine=1')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($user);
        $this->getJson('/api/itineraries')->assertJsonCount(2, 'data');
        $this->getJson('/api/itineraries?mine=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson("/api/itineraries/{$mine->slug}")->assertOk()->assertJsonPath('meta.can_post', true);
    }

    public function test_feed_comments_seals_and_notifications(): void
    {
        $author = User::factory()->create(['name' => 'Ana']);
        Sanctum::actingAs($author);
        $this->upload((string) Str::uuid());
        $entry = ItineraryEntry::sole();

        $fan = User::factory()->create(['name' => 'Rui']);
        Sanctum::actingAs($fan);

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'track')
            ->assertJsonPath('next_page', null);
        $this->getJson('/api/feed?source=mine')->assertJsonCount(0, 'data');

        $this->postJson("/api/entries/{$entry->id}/seal")
            ->assertOk()
            ->assertExactJson(['data' => ['count' => 1, 'mine' => true, 'recent' => ['Rui']]]);
        $this->postJson("/api/entries/{$entry->id}/comments", ['body' => 'Grande volta!'])->assertCreated();
        $this->postJson("/api/entries/{$entry->id}/comments", ['body' => ''])->assertUnprocessable();

        $this->getJson("/api/entries/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('data.seals.recent', ['Rui'])
            ->assertJsonPath('data.comments.0.body', 'Grande volta!');

        Sanctum::actingAs($author);
        $this->postJson("/api/entries/{$entry->id}/seal")->assertForbidden();
        $this->getJson('/api/notifications')->assertJsonCount(2, 'data')->assertJsonPath('data.0.read', false);
        $this->getJson('/api/me')->assertJsonPath('data.unread_notifications', 2);
        $this->postJson('/api/notifications/read')->assertNoContent();
        $this->getJson('/api/me')->assertJsonPath('data.unread_notifications', 0);
    }

    public function test_private_entries_are_closed_to_others(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->upload((string) Str::uuid(), visibility: 'private');
        $entry = ItineraryEntry::sole();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/entries/{$entry->id}")->assertForbidden();
        $this->postJson("/api/entries/{$entry->id}/comments", ['body' => 'Olá'])->assertForbidden();
        $this->postJson("/api/entries/{$entry->id}/seal")->assertForbidden();
    }

    public function test_a_poi_has_a_detail_page(): void
    {
        $poi = Poi::factory()->create(['name' => 'Fonte da Labruja']);
        $pending = Poi::factory()->pending()->create();

        $this->getJson("/api/pois/{$poi->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Fonte da Labruja')
            ->assertJsonPath('data.ratings.count', 0);
        $this->getJson("/api/pois/{$pending->id}")->assertForbidden();
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $ref, ?string $contents = null, string $visibility = 'public'): TestResponse
    {
        return $this->post('/api/tracks', [
            'file' => UploadedFile::fake()->createWithContent(
                'gravacao.gpx',
                $contents ?? (string) file_get_contents(base_path('tests/Fixtures/porto-vilarinho.gpx')),
            ),
            'name' => 'Porto a Vilarinho',
            'activity_type' => 'pilgrimage',
            'visibility' => $visibility,
            'client_ref' => $ref,
        ], ['Accept' => 'application/json']);
    }
}
