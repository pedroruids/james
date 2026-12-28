<?php

namespace Tests\Feature\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class StartItineraryTest extends TestCase
{
    use RefreshDatabase;

    private Itinerary $itinerary;

    private User $owner;

    private User $companion;

    private User $follower;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-28 12:00:00');
        $this->itinerary = Itinerary::factory()->create(['name' => 'Porto a Santiago']);
        $this->owner = $this->itinerary->user;
        $this->companion = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
        $this->follower = User::factory()->create(['name' => 'Rui']);
        $this->itinerary->addMember($this->companion, MemberRole::Companion);
        $this->itinerary->addMember($this->follower, MemberRole::Viewer);
    }

    public function test_the_owner_says_when_they_started_and_the_guests_see_it_in_the_feed(): void
    {
        $this->start($this->owner, '2026-12-28T08:15:00+01:00')->assertSessionHasNoErrors();

        $entry = ItineraryEntry::sole();
        $this->assertSame('start', $entry->type);
        $this->assertSame('2026-12-28T07:15:00+00:00', $entry->started_at?->toIso8601String());

        $this->actingAs($this->follower)->get(route('feed'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.data.0.type', 'start')
                ->where('entries.data.0.started_at', '2026-12-28T07:15:00+00:00')
                ->where('entries.data.0.itinerary.name', 'Porto a Santiago'));

        foreach ([$this->follower, $this->companion] as $guest) {
            $data = $guest->notifications()->sole()->data;
            $this->assertSame('start', $data['kind']);
            $this->assertSame('2026-12-28T07:15:00+00:00', $data['started_at']);
        }
        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_a_companion_confirms_their_own_start(): void
    {
        $this->start($this->owner, '2026-12-28T08:00:00Z');

        $this->actingAs($this->companion)->get(route('itineraries.show', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canStart', true)
                ->where('canPost', true)
                ->has('crew', 2)
                ->where('crew.0.owner', true)
                ->where('crew.0.started_at', '2026-12-28T08:00:00+00:00')
                ->where('crew.1.user.name', 'Ana')
                ->where('crew.1.started_at', null));

        $this->start($this->companion)->assertSessionHasNoErrors();

        $this->assertSame('2026-12-28T12:00:00+00:00', $this->itinerary->startOf($this->companion)?->started_at?->toIso8601String());
        $this->assertSame('Ana', $this->owner->notifications()->sole()->data['actor']['name']);
    }

    public function test_the_route_page_highlights_what_comes_next(): void
    {
        $phase = fn (?User $user, string $phase, bool $people) => ($user ? $this->actingAs($user) : $this)
            ->get(route('itineraries.show', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('header.phase', $phase)
                ->where('header.has_people', $people));

        $this->itinerary->addLeg(Track::factory()->create());
        $this->itinerary->update(['visibility' => 'public', 'starts_on' => '2027-01-10']);
        $phase(null, 'before', false);
        $phase($this->owner, 'before', true);

        $this->itinerary->update(['starts_on' => '2026-12-28']);
        $phase($this->owner, 'departure', true);
        $phase($this->companion, 'departure', true);
        // Quem só acompanha não começa a rota.
        $phase($this->follower, 'before', true);

        $this->start($this->owner);
        $phase($this->owner, 'started', true);
        $phase($this->companion, 'departure', true);
    }

    public function test_starting_again_only_corrects_the_time(): void
    {
        $this->start($this->owner, '2026-12-28T08:00:00Z');
        $this->start($this->owner, '2026-12-28T06:30:00Z')->assertSessionHasNoErrors();

        $this->assertSame('2026-12-28T06:30:00+00:00', ItineraryEntry::sole()->started_at?->toIso8601String());
        $this->assertSame(1, $this->follower->notifications()->count());

        // Apagar a entrada anula o início.
        $this->actingAs($this->owner)->delete(route('itinerary-entries.destroy', ItineraryEntry::sole()))->assertRedirect();
        $this->assertNull($this->itinerary->startOf($this->owner));
    }

    public function test_a_start_cannot_be_in_the_future(): void
    {
        $this->start($this->owner, '2026-12-28T13:00:00Z')->assertSessionHasErrors('started_at');
        $this->start($this->owner, 'amanhã de manhã')->assertSessionHasErrors('started_at');
        $this->assertSame(0, ItineraryEntry::count());
    }

    public function test_followers_and_strangers_do_not_start_the_route(): void
    {
        $this->itinerary->addMember($editor = User::factory()->create(), MemberRole::Editor);

        foreach ([$this->follower, $editor, User::factory()->create()] as $user) {
            $this->start($user)->assertForbidden();
        }
    }

    public function test_on_a_public_route_only_the_owner_and_guests_see_who_started(): void
    {
        $this->start($this->owner);
        $entry = ItineraryEntry::sole();
        $stranger = User::factory()->create();

        $this->get(route('itineraries.show', $this->itinerary))->assertOk();
        $this->actingAs($stranger)->get(route('itineraries.show', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('crew', null)
                ->where('canStart', false)
                ->has('itinerary.entries', 0));
        $this->actingAs($stranger)->get(route('feed'))
            ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0)->has('itineraries', 0));
        $this->actingAs($stranger)->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Olá'])->assertForbidden();

        auth()->logout();
        $this->get(route('itineraries.show', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('crew', null)->has('itinerary.entries', 0));

        $this->actingAs($this->follower)
            ->post(route('itinerary-entries.comments.store', $entry), ['body' => 'Boa viagem!'])
            ->assertSessionHasNoErrors();
    }

    public function test_inviting_to_do_the_route_is_a_different_notice_from_inviting_to_follow(): void
    {
        $friend = User::factory()->create(['email' => 'rita@example.com']);

        $this->actingAs($this->owner)->post(route('itineraries.members.store', $this->itinerary), [
            'email' => 'rita@example.com', 'role' => 'companion',
        ])->assertSessionHasNoErrors();
        $this->assertSame('companion', $friend->notifications()->sole()->data['kind']);

        // Quem acompanhava passa a fazer a rota.
        $member = $this->itinerary->members()->where('user_id', $this->follower->id)->sole();
        $this->patch(route('itineraries.members.update', [$this->itinerary, $member]), ['role' => 'companion']);
        $this->assertSame('companion', $this->follower->notifications()->sole()->data['kind']);

        // Um link para acompanhar não tira a rota a quem a faz.
        $invite = $this->itinerary->invites()->create(['role' => 'editor']);
        $this->actingAs($friend)->get(route('itineraries.invites.accept', $invite));
        $this->assertSame(MemberRole::Companion, $this->itinerary->fresh()?->roleOf($friend));
    }

    public function test_the_app_starts_and_undoes(): void
    {
        $url = '/api/itineraries/'.$this->itinerary->slug;
        $this->postJson("$url/start")->assertUnauthorized();

        Sanctum::actingAs($this->follower);
        $this->postJson("$url/start")->assertForbidden();

        Sanctum::actingAs($this->companion);
        $this->postJson("$url/start")->assertOk()->assertJsonPath('data.1.started_at', '2026-12-28T12:00:00+00:00');

        // As versões antigas da app não conhecem o tipo `start`.
        $this->getJson($url)
            ->assertJsonPath('meta.can_start', true)
            ->assertJsonPath('meta.crew.1.user.name', 'Ana')
            ->assertJsonPath('data.entries.0.type', 'note')
            ->assertJsonPath('data.entries.0.started_at', '2026-12-28T12:00:00+00:00');
        $this->getJson('/api/feed')->assertJsonPath('data.0.type', 'note');

        $this->deleteJson("$url/start")->assertOk()->assertJsonPath('data.1.started_at', null);
        $this->assertSame(0, ItineraryEntry::count());
    }

    /**
     * @return TestResponse<Response>
     */
    private function start(User $user, ?string $at = null): TestResponse
    {
        return $this->actingAs($user)->post(route('itineraries.start', $this->itinerary), ['started_at' => $at]);
    }
}
