<?php

namespace Tests\Feature\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_feed_page_lists_routes_and_entries_from_mine_shared_and_public(): void
    {
        $user = User::factory()->create();
        $mine = Itinerary::factory()->for($user)->create(['name' => 'Minha']);
        $shared = Itinerary::factory()->private()->create(['name' => 'Do grupo']);
        $shared->addMember($user, MemberRole::Viewer);
        $public = Itinerary::factory()->create(['name' => 'Pública']);
        Itinerary::factory()->create(['name' => 'Pública sem nada']);
        $private = Itinerary::factory()->private()->create();

        $this->note($mine, $user, 'Nota minha', '-3 hours');
        $this->note($shared, $shared->user, 'Nota do grupo', '-2 hours');
        $this->note($public, $public->user, 'Nota pública', '-1 hour');
        $this->note($private, $private->user, 'Privada', 'now');

        $this->actingAs($user)->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('feed')
                ->has('itineraries', 3)
                ->where('itineraries.0.name', 'Pública')
                ->where('itineraries.0.source', 'public')
                ->where('itineraries.0.entries_count', 1)
                ->has('entries.data', 3)
                ->where('entries.data.0.title', 'Nota pública')
                ->where('selected', null));

        $this->actingAs($user)->get(route('feed', ['origem' => 'shared']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('itineraries', 1)
                ->has('entries.data', 1)
                ->where('entries.data.0.source', 'shared'));

        $this->actingAs($user)->get(route('feed', ['rota' => $mine->slug]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('selected.name', 'Minha')
                ->where('selected.can_post', true)
                ->has('entries.data', 1));

        $this->actingAs($user)->get(route('feed', ['rota' => $private->slug]))->assertForbidden();
    }

    public function test_users_who_see_the_feed_seal_and_comment(): void
    {
        $itinerary = Itinerary::factory()->create();
        $entry = $this->note($itinerary, $itinerary->user, 'Ponte de Lima', 'now');
        $fan = User::factory()->create();

        $this->actingAs($fan)->post(route('itinerary-entries.seal', $entry))->assertRedirect();
        $this->actingAs($fan)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Que bonito!'])
            ->assertSessionHasNoErrors();

        $this->actingAs($fan)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('itinerary.entries.0.seals.count', 1)
                ->where('itinerary.entries.0.seals.mine', true)
                ->where('itinerary.entries.0.can_interact', true)
                ->where('itinerary.entries.0.comments.0.body', 'Que bonito!')
                ->where('itinerary.entries.0.comments.0.can_delete', true));

        // Carimbar outra vez tira o carimbo.
        $this->actingAs($fan)->post(route('itinerary-entries.seal', $entry));
        $this->assertSame(0, $entry->seals()->count());

        // O dono da rota pode apagar comentários; outros não.
        $comment = ItineraryEntryComment::sole();
        $this->actingAs(User::factory()->create())->delete(route('itinerary-entries.comments.destroy', $comment))->assertForbidden();
        $this->actingAs($itinerary->user)->delete(route('itinerary-entries.comments.destroy', $comment))->assertRedirect();
        $this->assertSame(0, ItineraryEntryComment::count());
    }

    public function test_nobody_outside_a_closed_feed_can_interact(): void
    {
        $itinerary = Itinerary::factory()->create(['feed_visibility' => 'members']);
        $entry = $this->note($itinerary, $itinerary->user, 'Só grupo', 'now');
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->post(route('itinerary-entries.seal', $entry))->assertForbidden();
        $this->actingAs($stranger)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Olá'])->assertForbidden();

        $friend = User::factory()->create();
        $itinerary->addMember($friend, MemberRole::Viewer);
        $this->actingAs($friend)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Olá'])
            ->assertSessionHasNoErrors();
    }

    private function note(Itinerary $itinerary, User $user, string $title, string $when): ItineraryEntry
    {
        $entry = new ItineraryEntry(['type' => 'note', 'title' => $title]);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $user->id;
        $entry->created_at = now()->modify($when);
        $entry->save();

        return $entry;
    }
}
