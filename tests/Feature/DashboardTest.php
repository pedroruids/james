<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_the_dashboard_shows_what_i_touched_last(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for($user)->create(['distance_m' => 12000, 'updated_at' => now()->subHour()]);
        $mine = Itinerary::factory()->for($user)->create(['name' => 'Minha']);
        Itinerary::factory()->create(['name' => 'De outro', 'visibility' => 'public']);
        Track::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('next', null)
                ->has('recent', 2)
                ->where('recent.0.kind', 'itinerary')
                ->where('recent.0.itinerary.id', $mine->id)
                ->where('recent.1.kind', 'track')
                ->where('recent.1.track.id', $track->id)
                ->where('moderation', null));
    }

    public function test_the_next_route_is_the_closest_one_still_to_do(): void
    {
        $this->travelTo('2026-12-28T12:00:00Z');
        $user = User::factory()->create();
        $this->route($user, 'Já feita', '2026-12-20');
        $this->route($user, 'Mais tarde', '2027-03-01');
        $next = $this->route($user, 'A seguir', '2027-01-10');
        Itinerary::factory()->for($user)->create(['name' => 'Vazia', 'starts_on' => '2026-12-29']);
        $this->route(User::factory()->create(), 'De outro', '2026-12-29');

        $next->stops()->create([
            'itinerary_track_id' => $next->stages()->firstOrFail()->id,
            'kind' => 'sleep',
            'name' => 'Albergue',
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('next.name', 'A seguir')
                ->where('next.phase', 'before')
                ->where('next.can_edit', true)
                ->where('next.totals.stages', 2)
                ->where('next.without_bed', 1)
                ->has('next.legs', 2));
    }

    public function test_a_route_already_going_comes_before_the_next_one(): void
    {
        $this->travelTo('2026-12-28T12:00:00Z');
        $user = User::factory()->create();
        $this->route($user, 'A seguir', '2027-01-10');
        $this->route($user, 'Hoje é o último dia', '2026-12-27');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('next.name', 'Hoje é o último dia')
                ->where('next.phase', 'departure'));
    }

    public function test_a_companion_sees_the_route_but_a_follower_does_not(): void
    {
        $route = $this->route(User::factory()->create(), 'Do grupo', null);
        $companion = User::factory()->create();
        $follower = User::factory()->create();
        $route->addMember($companion, MemberRole::Companion);
        $route->addMember($follower, MemberRole::Viewer);

        $this->actingAs($companion)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('next.name', 'Do grupo')->where('next.can_edit', false));
        $this->actingAs($follower)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('next', null));
    }

    public function test_admins_see_what_waits_for_moderation()
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('moderation.pois', 0)
                ->where('moderation.claims', 0));
    }

    public function test_the_dashboard_feed_mixes_my_shared_and_public_routes()
    {
        $user = User::factory()->create();
        $mine = Itinerary::factory()->for($user)->create(['name' => 'Minha']);
        $shared = Itinerary::factory()->private()->create(['name' => 'Do grupo']);
        $shared->addMember($user, MemberRole::Editor);
        $public = Itinerary::factory()->create(['name' => 'Pública']);
        $closedFeed = Itinerary::factory()->create(['feed_visibility' => 'members']);
        $private = Itinerary::factory()->private()->create();

        $this->note($mine, 'Nota minha', '-3 hours');
        $this->note($shared, 'Nota do grupo', '-2 hours');
        $this->note($public, 'Nota pública', '-1 hour');
        $this->note($closedFeed, 'Feed fechado', 'now');
        $this->note($private, 'Rota privada', 'now');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('feed', 3)
                ->where('feed.0.seals.count', 0)
                ->where('feed.0.title', 'Nota pública')
                ->where('feed.0.source', 'public')
                ->where('feed.0.itinerary.name', 'Pública')
                ->where('feed.1.source', 'shared')
                ->where('feed.2.source', 'mine')
                ->where('feed.2.can_delete', true));

        $this->actingAs($user)->get(route('dashboard', ['origem' => 'shared']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('source', 'shared')
                ->has('feed', 1)
                ->where('feed.0.title', 'Nota do grupo'));
    }

    /** Uma rota de dois dias. */
    private function route(User $user, string $name, ?string $startsOn): Itinerary
    {
        $itinerary = Itinerary::factory()->for($user)->create(['name' => $name, 'starts_on' => $startsOn]);
        $itinerary->addLeg(Track::factory()->for($user)->create());
        $itinerary->addLeg(Track::factory()->for($user)->create());

        return $itinerary;
    }

    private function note(Itinerary $itinerary, string $title, string $when): void
    {
        $entry = new ItineraryEntry(['type' => 'note', 'title' => $title]);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $itinerary->user_id;
        $entry->created_at = now()->modify($when);
        $entry->save();
    }
}
