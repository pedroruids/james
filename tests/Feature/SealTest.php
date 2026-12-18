<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Seal;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SealTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_route_can_be_sealed_and_unsealed_and_the_page_shows_who_sealed(): void
    {
        $itinerary = Itinerary::factory()->create(['name' => 'Caminho']);
        $ana = User::factory()->create(['name' => 'Ana']);
        $rui = User::factory()->create(['name' => 'Rui']);

        $this->actingAs($ana)->post(route('itineraries.seal', $itinerary))->assertRedirect();
        $this->actingAs($rui)->post(route('itineraries.seal', $itinerary))->assertRedirect();

        $this->actingAs($ana)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('seals.count', 2)
                ->where('seals.mine', true)
                ->where('seals.recent', ['Rui', 'Ana'])
                ->where('canSeal', true));

        // Carimbar outra vez tira o carimbo.
        $this->actingAs($ana)->post(route('itineraries.seal', $itinerary));
        $this->assertSame(1, $itinerary->seals()->count());

        $this->get(route('itineraries.index'))
            ->assertInertia(fn (Assert $page) => $page->where('itineraries.data.0.seals_count', 1));
    }

    public function test_nobody_seals_their_own_things_or_what_they_cannot_see(): void
    {
        $itinerary = Itinerary::factory()->create();
        $private = Itinerary::factory()->private()->create();
        $track = Track::factory()->create();

        // Sem conta vai para o login.
        $this->post(route('itineraries.seal', $itinerary))->assertRedirect();

        $this->actingAs($itinerary->user)->post(route('itineraries.seal', $itinerary))->assertForbidden();
        $this->actingAs($track->user)->post(route('tracks.seal', $track))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('itineraries.seal', $private))->assertForbidden();

        $this->actingAs($itinerary->user)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('canSeal', false));

        $this->assertSame(0, Seal::count());
    }

    public function test_tracks_can_be_sealed_and_the_list_shows_the_count(): void
    {
        $track = Track::factory()->create();
        $fan = User::factory()->create();

        $this->actingAs($fan)->post(route('tracks.seal', $track))->assertRedirect();

        $this->actingAs($fan)->get(route('tracks.show', $track))
            ->assertInertia(fn (Assert $page) => $page
                ->where('seals.count', 1)
                ->where('seals.mine', true)
                ->where('canSeal', true));

        $this->get(route('tracks.index'))
            ->assertInertia(fn (Assert $page) => $page->where('tracks.data.0.seals_count', 1));

        $data = $track->user->notifications()->sole()->data;
        $this->assertSame('seal', $data['kind']);
        $this->assertSame('track', $data['target']);
        $this->assertSame($track->id, $data['track']['id']);

        $this->actingAs($track->user)->get(route('notifications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('notifications.data.0.url', route('tracks.show', $track)));
    }

    public function test_comments_can_be_sealed_by_who_sees_the_feed_and_the_author_is_notified(): void
    {
        $itinerary = Itinerary::factory()->create(['feed_visibility' => 'members']);
        $friend = User::factory()->create();
        $itinerary->addMember($friend, MemberRole::Viewer);
        $entry = $this->note($itinerary, $itinerary->user);
        $comment = $this->comment($entry, $friend, 'Boa!');

        $this->actingAs(User::factory()->create())->post(route('itinerary-entries.comments.seal', $comment))->assertForbidden();
        $this->actingAs($friend)->post(route('itinerary-entries.comments.seal', $comment))->assertForbidden();

        $this->actingAs($itinerary->user)->post(route('itinerary-entries.comments.seal', $comment))->assertRedirect();
        $this->actingAs($friend)->post(route('itinerary-entries.seal', $entry))->assertRedirect();

        $this->actingAs($friend)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('itinerary.entries.0.seals.count', 1)
                ->where('itinerary.entries.0.seals.mine', true)
                ->where('itinerary.entries.0.can_seal', true)
                ->where('itinerary.entries.0.comments.0.seals.count', 1)
                ->where('itinerary.entries.0.comments.0.seals.mine', false)
                ->where('itinerary.entries.0.comments.0.can_seal', false));

        $this->assertSame(['seal'], $friend->notifications()->pluck('data')->pluck('kind')->all());
        $this->assertSame('comment', $friend->notifications()->sole()->data['target']);
        $this->assertSame('entry', $itinerary->user->notifications()->sole()->data['target']);
    }

    public function test_deleting_an_entry_or_a_route_removes_their_seals(): void
    {
        $itinerary = Itinerary::factory()->create();
        $fan = User::factory()->create();
        $entry = $this->note($itinerary, $itinerary->user);
        $comment = $this->comment($entry, $itinerary->user, 'Olá');
        $entry->toggleSeal($fan);
        $comment->toggleSeal($fan);
        $itinerary->toggleSeal($fan);
        $other = $this->note($itinerary, $itinerary->user);
        $other->toggleSeal($fan);

        $entry->delete();
        $this->assertSame(2, Seal::count());

        $itinerary->delete();
        $this->assertSame(0, Seal::count());
    }

    private function note(Itinerary $itinerary, User $user): ItineraryEntry
    {
        $entry = new ItineraryEntry(['type' => 'note', 'title' => 'Ponte de Lima']);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $user->id;
        $entry->save();

        return $entry;
    }

    private function comment(ItineraryEntry $entry, User $user, string $body): ItineraryEntryComment
    {
        $comment = new ItineraryEntryComment(['body' => $body]);
        $comment->itinerary_entry_id = $entry->id;
        $comment->user_id = $user->id;
        $comment->save();

        return $comment;
    }
}
