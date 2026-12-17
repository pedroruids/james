<?php

namespace Tests\Feature\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_entry_notifies_the_owner_and_members_but_not_the_author(): void
    {
        $itinerary = Itinerary::factory()->private()->create(['name' => 'Caminho']);
        $editor = User::factory()->create(['name' => 'Ana']);
        $viewer = User::factory()->create();
        $itinerary->addMember($editor, MemberRole::Editor);
        $itinerary->addMember($viewer, MemberRole::Viewer);

        $this->actingAs($editor)->post(route('itineraries.entries.store', $itinerary), [
            'type' => 'note',
            'title' => 'Chegámos',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $itinerary->user->unreadNotifications()->count());
        $this->assertSame(1, $viewer->unreadNotifications()->count());
        $this->assertSame(0, $editor->notifications()->count());

        $data = $itinerary->user->notifications()->sole()->data;
        $this->assertSame('entry', $data['kind']);
        $this->assertSame('Ana', $data['actor']['name']);
        $this->assertSame('Chegámos', $data['title']);
    }

    public function test_a_comment_notifies_the_entry_author_the_owner_and_earlier_commenters(): void
    {
        $itinerary = Itinerary::factory()->create();
        $author = User::factory()->create();
        $itinerary->addMember($author, MemberRole::Editor);
        $entry = new ItineraryEntry(['type' => 'note', 'title' => 'Fonte']);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $author->id;
        $entry->save();

        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Boa água?']);
        $this->actingAs($second)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Sim!']);

        $this->assertSame(2, $author->notifications()->count());
        $this->assertSame(2, $itinerary->user->notifications()->count());
        $this->assertSame(1, $first->notifications()->count());
        $this->assertSame(0, $second->notifications()->count());
        $this->assertSame('Sim!', $first->notifications()->sole()->data['excerpt']);
    }

    public function test_invites_notify_the_guest_and_joining_by_link_notifies_the_owner(): void
    {
        $itinerary = Itinerary::factory()->create();
        $guest = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($itinerary->user)->post(route('itineraries.members.store', $itinerary), [
            'email' => 'ana@example.com',
            'role' => 'viewer',
        ]);
        $this->assertSame('invite', $guest->notifications()->sole()->data['kind']);

        $invite = $itinerary->invites()->create(['role' => 'editor', 'created_by_id' => $itinerary->user_id]);
        $newcomer = User::factory()->create();
        $this->actingAs($newcomer)->get(route('itineraries.invites.accept', $invite));
        $this->assertSame('joined', $itinerary->user->notifications()->sole()->data['kind']);
    }

    public function test_the_notifications_page_lists_and_marks_as_read(): void
    {
        $itinerary = Itinerary::factory()->create();
        $fan = User::factory()->create();
        $entry = new ItineraryEntry(['type' => 'note', 'title' => 'Fonte']);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $itinerary->user_id;
        $entry->save();
        $this->actingAs($fan)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Olá']);

        $owner = $itinerary->user;
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 1));

        $this->actingAs($owner)->get(route('notifications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('notifications')
                ->where('notifications.data.0.kind', 'comment')
                ->where('notifications.data.0.read', false)
                ->where('notifications.data.0.url', route('feed', ['rota' => $itinerary->slug]))
                ->where('unreadNotifications', 0));

        $this->assertSame(0, $owner->unreadNotifications()->count());

        $this->actingAs($owner)->delete(route('notifications.destroy'))->assertRedirect();
        $this->assertSame(0, $owner->notifications()->count());
    }
}
