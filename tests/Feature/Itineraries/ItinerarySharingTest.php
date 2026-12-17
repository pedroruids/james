<?php

namespace Tests\Feature\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ItinerarySharingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_private_itinerary_is_only_seen_by_the_owner_and_members(): void
    {
        $itinerary = Itinerary::factory()->private()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();
        $itinerary->addMember($friend, MemberRole::Viewer);

        $this->get(route('itineraries.show', $itinerary))->assertForbidden();
        $this->actingAs($stranger)->get(route('itineraries.show', $itinerary))->assertForbidden();
        $this->actingAs($friend)->get(route('itineraries.show', $itinerary))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canEdit', false)
                ->where('canPost', false)
                ->where('membership.role', 'viewer')
                ->where('sharing', null));
    }

    public function test_an_unlisted_itinerary_opens_with_the_link_and_stays_out_of_lists(): void
    {
        $itinerary = Itinerary::factory()->unlisted()->create(['name' => 'Por link']);
        $this->assertNotNull($itinerary->share_token);

        $this->get(route('itineraries.show', $itinerary))->assertForbidden();
        $this->get(route('itineraries.index'))
            ->assertInertia(fn (Assert $page) => $page->has('itineraries.data', 0));

        $this->get(route('itineraries.show', ['itinerary' => $itinerary, 'chave' => 'errada']))->assertForbidden();
        $this->get(route('itineraries.show', ['itinerary' => $itinerary, 'chave' => $itinerary->share_token]))->assertOk();

        // A sessão lembra a chave: o GPX abre sem a repetir.
        $this->get(route('itineraries.download', $itinerary))->assertOk();

        // Com um link novo, o antigo deixa de valer.
        $this->actingAs($itinerary->user)->post(route('itineraries.link.regenerate', $itinerary))->assertRedirect();
        auth()->logout();
        $this->get(route('itineraries.show', $itinerary))->assertForbidden();
    }

    public function test_the_feed_can_be_only_for_members_on_a_public_itinerary(): void
    {
        $itinerary = Itinerary::factory()->create(['feed_visibility' => 'members']);
        $this->note($itinerary, $itinerary->user, 'Só para o grupo');
        $friend = User::factory()->create();
        $itinerary->addMember($friend, MemberRole::Viewer);

        $this->get(route('itineraries.show', $itinerary))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('itinerary.feed_hidden', true)
                ->has('itinerary.entries', 0));

        $this->actingAs($friend)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('itinerary.feed_hidden', false)
                ->where('itinerary.entries.0.title', 'Só para o grupo'));
    }

    public function test_the_owner_invites_by_email_and_editors_write_in_the_feed(): void
    {
        $itinerary = Itinerary::factory()->private()->create();
        $friend = User::factory()->create(['email' => 'amiga@example.com']);

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.members.store', $itinerary), ['email' => 'AMIGA@example.com', 'role' => 'viewer'])
            ->assertSessionHasNoErrors();
        $this->assertSame(MemberRole::Viewer, $itinerary->roleOf($friend));

        // Quem só vê não escreve.
        $this->actingAs($friend)
            ->post(route('itineraries.entries.store', $itinerary), ['type' => 'note', 'title' => 'Olá'])
            ->assertForbidden();

        $member = $itinerary->members()->sole();
        $this->actingAs($itinerary->user)
            ->patch(route('itineraries.members.update', [$itinerary, $member]), ['role' => 'editor'])
            ->assertSessionHasNoErrors();

        $this->actingAs($friend)
            ->post(route('itineraries.entries.store', $itinerary), ['type' => 'note', 'title' => 'Chegámos a Ponte de Lima'])
            ->assertSessionHasNoErrors();
        $entry = ItineraryEntry::sole();
        $this->assertSame($friend->id, $entry->user_id);

        // O convidado não planeia a rota.
        $this->actingAs($friend)->get(route('itineraries.edit', $itinerary))->assertForbidden();

        // O convidado apaga as suas entradas, mas não as do dono; o dono apaga todas.
        $ownerNote = $this->note($itinerary, $itinerary->user, 'Do dono');
        $this->actingAs($friend)->delete(route('itinerary-entries.destroy', $ownerNote))->assertForbidden();
        $this->actingAs($friend)->delete(route('itinerary-entries.destroy', $entry))->assertRedirect();
        $this->actingAs($itinerary->user)->delete(route('itinerary-entries.destroy', $ownerNote))->assertRedirect();
        $this->assertSame(0, ItineraryEntry::count());
    }

    public function test_inviting_an_unknown_email_asks_for_an_invite_link(): void
    {
        $itinerary = Itinerary::factory()->create();

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.members.store', $itinerary), ['email' => 'ninguem@example.com', 'role' => 'viewer'])
            ->assertSessionHasErrors('email');
    }

    public function test_an_invite_link_adds_whoever_opens_it(): void
    {
        $itinerary = Itinerary::factory()->private()->create();

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.invites.store', $itinerary), ['role' => 'editor'])
            ->assertSessionHasNoErrors();
        $invite = $itinerary->invites()->sole();

        // Sem sessão, vai primeiro ao login.
        auth()->logout();
        $this->get(route('itineraries.invites.accept', $invite))->assertRedirect(route('login'));

        $friend = User::factory()->create();
        $this->actingAs($friend)->get(route('itineraries.invites.accept', $invite))
            ->assertRedirect(route('itineraries.show', $itinerary));
        $this->assertSame(MemberRole::Editor, $itinerary->roleOf($friend));
        $this->assertSame(1, $invite->fresh()->uses);

        // O dono que abre o próprio link não passa a convidado.
        $this->actingAs($itinerary->user)->get(route('itineraries.invites.accept', $invite));
        $this->assertSame(1, $itinerary->members()->count());

        // Um link de leitura não tira a escrita a quem já a tem.
        $viewerInvite = $itinerary->invites()->create(['role' => 'viewer']);
        $this->actingAs($friend)->get(route('itineraries.invites.accept', $viewerInvite));
        $this->assertSame(MemberRole::Editor, $itinerary->fresh()->roleOf($friend));

        // Link apagado deixa de funcionar.
        $this->actingAs($itinerary->user)
            ->delete(route('itineraries.invites.destroy', [$itinerary, $invite->id]))
            ->assertRedirect();
        $this->actingAs(User::factory()->create())->get(route('itineraries.invites.accept', $invite))->assertNotFound();
    }

    public function test_only_the_owner_manages_sharing_and_members_can_leave(): void
    {
        $itinerary = Itinerary::factory()->private()->create();
        $friend = User::factory()->create();
        $member = $itinerary->addMember($friend, MemberRole::Editor);
        $this->assertNotNull($member);

        $this->actingAs($friend)
            ->post(route('itineraries.invites.store', $itinerary), ['role' => 'editor'])
            ->assertForbidden();
        $this->actingAs($friend)
            ->post(route('itineraries.members.store', $itinerary), ['email' => $friend->email, 'role' => 'editor'])
            ->assertForbidden();

        $this->actingAs($friend)
            ->delete(route('itineraries.members.destroy', [$itinerary, $member]))
            ->assertRedirect(route('dashboard'));
        $this->assertSame(0, $itinerary->members()->count());
    }

    public function test_members_see_shared_itineraries_in_the_list(): void
    {
        $itinerary = Itinerary::factory()->private()->create(['name' => 'Do grupo']);
        $friend = User::factory()->create();
        $itinerary->addMember($friend, MemberRole::Viewer);

        $this->actingAs($friend)->get(route('itineraries.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('itineraries.data', 1)
                ->where('itineraries.data.0.name', 'Do grupo'));
    }

    public function test_the_owner_changes_visibility_and_feed_visibility(): void
    {
        $itinerary = Itinerary::factory()->create();

        $this->actingAs($itinerary->user)->patch(route('itineraries.update', $itinerary), [
            'name' => $itinerary->name,
            'activity_type' => 'hiking',
            'visibility' => 'unlisted',
            'feed_visibility' => 'members',
        ])->assertSessionHasNoErrors();

        $itinerary->refresh();
        $this->assertSame('unlisted', $itinerary->visibility->value);
        $this->assertSame('members', $itinerary->feed_visibility->value);
        $this->assertNotNull($itinerary->share_token);

        $this->actingAs($itinerary->user)->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sharing.share_url', route('itineraries.show', ['itinerary' => $itinerary, 'chave' => $itinerary->share_token])));
    }

    private function note(Itinerary $itinerary, User $user, string $title): ItineraryEntry
    {
        $entry = new ItineraryEntry(['type' => 'note', 'title' => $title]);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $user->id;
        $entry->save();

        return $entry;
    }
}
