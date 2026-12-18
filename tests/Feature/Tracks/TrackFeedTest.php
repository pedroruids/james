<?php

namespace Tests\Feature\Tracks;

use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Seal;
use App\Models\Track;
use App\Models\User;
use App\Notifications\FeedActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Trilhos carregados aparecem no feed: de todos se forem públicos, só no do
 * autor se forem privados.
 */
class TrackFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_an_uploaded_public_track_appears_in_everyones_feed(): void
    {
        $author = User::factory()->create(['name' => 'Ana']);
        $this->upload($author, 'public');

        $track = Track::sole();
        $entry = ItineraryEntry::sole();
        $this->assertSame(ItineraryEntry::TYPE_TRACK, $entry->type);
        $this->assertSame($track->id, $entry->track_id);
        $this->assertNull($entry->itinerary_id);

        $other = User::factory()->create();

        $this->actingAs($other)->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('entries.data', 1)
                ->where('entries.data.0.type', 'track')
                ->where('entries.data.0.source', 'public')
                ->where('entries.data.0.itinerary', null)
                ->where('entries.data.0.user.name', 'Ana')
                ->where('entries.data.0.track.id', $track->id)
                ->where('entries.data.0.track.name', $track->name)
                ->where('entries.data.0.track.geometry.type', 'LineString')
                ->where('entries.data.0.can_interact', true)
                ->where('entries.data.0.can_seal', true)
                ->where('entries.data.0.can_delete', false));

        $this->actingAs($author)->get(route('feed', ['origem' => 'mine']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('entries.data', 1)
                ->where('entries.data.0.source', 'mine')
                ->where('entries.data.0.can_seal', false));

        $this->actingAs($other)->get(route('feed', ['origem' => 'shared']))
            ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));

        $this->actingAs($other)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('feed', 1)
                ->where('feed.0.track.id', $track->id));
    }

    public function test_a_private_track_only_shows_in_its_authors_feed(): void
    {
        $author = User::factory()->create();
        $this->upload($author, 'private');

        $this->actingAs($author)->get(route('feed'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('entries.data', 1)
                ->where('entries.data.0.track.visibility', 'private'));

        $this->actingAs(User::factory()->create())->get(route('feed'))
            ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));

        $this->actingAs(User::factory()->create())
            ->post(route('itinerary-entries.comments.store', ItineraryEntry::sole()), ['body' => 'Olá'])
            ->assertForbidden();
    }

    public function test_others_comment_and_seal_the_track_from_the_feed(): void
    {
        $author = User::factory()->create();
        $this->upload($author, 'public');
        $entry = ItineraryEntry::sole();
        $fan = User::factory()->create();

        $this->actingAs($fan)
            ->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Grande volta!'])
            ->assertSessionHasNoErrors();

        // O carimbo de um trilho carregado fica no próprio trilho.
        $this->actingAs($fan)->post(route('itinerary-entries.seal', $entry))->assertRedirect();
        $this->assertSame(1, Track::sole()->seals()->count());
        $this->assertSame(0, $entry->seals()->count());

        $this->actingAs($author)->post(route('itinerary-entries.seal', $entry))->assertForbidden();

        $notifications = $author->notifications()->get();
        $this->assertCount(2, $notifications);
        $comment = $notifications->firstWhere('data.kind', FeedActivity::COMMENT);
        $this->assertNull($comment->data['itinerary']);
        $this->assertSame(Track::sole()->id, $comment->data['track']['id']);

        $this->actingAs($author)->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('notifications.data', 2));

        $this->actingAs($author)->get(route('feed'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.data.0.seals.count', 1)
                ->where('entries.data.0.comments.0.body', 'Grande volta!')
                ->where('entries.data.0.comments.0.can_delete', true));
    }

    public function test_deleting_the_track_removes_it_from_the_feed(): void
    {
        $author = User::factory()->create();
        $this->upload($author, 'public');
        $entry = ItineraryEntry::sole();

        $fan = User::factory()->create();
        $this->actingAs($fan)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Top']);
        $comment = ItineraryEntryComment::sole();
        $this->actingAs($author)->post(route('itinerary-entries.comments.seal', $comment))->assertRedirect();
        $this->assertSame(1, Seal::query()->count());

        // A entrada não se apaga sozinha: sai com o trilho.
        $this->actingAs($author)->delete(route('itinerary-entries.destroy', $entry))->assertForbidden();
        $this->actingAs($author)->delete(route('tracks.destroy', Track::sole()))->assertRedirect();

        $this->assertModelMissing($entry);
        $this->assertSame(0, Seal::query()->count());
    }

    public function test_a_track_that_becomes_private_leaves_other_feeds(): void
    {
        $author = User::factory()->create();
        $this->upload($author, 'public');
        Track::sole()->update(['visibility' => 'private']);

        $this->actingAs(User::factory()->create())->get(route('feed', ['origem' => 'public']))
            ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));
    }

    private function upload(User $user, string $visibility): void
    {
        $this->actingAs($user)->post(route('tracks.store'), [
            'file' => UploadedFile::fake()->createWithContent(
                'porto-vilarinho.gpx',
                file_get_contents(base_path('tests/Fixtures/porto-vilarinho.gpx')),
            ),
            'activity_type' => 'pilgrimage',
            'visibility' => $visibility,
        ])->assertSessionHasNoErrors();
    }
}
