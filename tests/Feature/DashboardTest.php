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

    public function test_the_dashboard_shows_my_routes_and_tracks_and_others_to_discover()
    {
        $user = User::factory()->create();
        Track::factory()->for($user)->create(['distance_m' => 12000]);
        $mine = Itinerary::factory()->for($user)->create(['name' => 'Minha']);
        Itinerary::factory()->create(['name' => 'De outro', 'visibility' => 'public']);
        Itinerary::factory()->create(['name' => 'Privada de outro', 'visibility' => 'private']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('stats.tracks', 1)
                ->where('stats.distance_m', 12000)
                ->where('stats.itineraries', 1)
                ->has('myItineraries', 1, fn (Assert $i) => $i->where('id', $mine->id)->etc())
                ->has('discover', 1, fn (Assert $i) => $i->where('name', 'De outro')->etc())
                ->has('tracks', 1)
                ->where('moderation', null));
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
                ->has('shared', 1, fn (Assert $i) => $i->where('name', 'Do grupo')->etc())
                ->has('feed', 3)
                ->where('feed.0.likes_count', 0)
                ->where('feed.0.title', 'Nota pública')
                ->where('feed.0.source', 'public')
                ->where('feed.0.itinerary.name', 'Pública')
                ->where('feed.1.source', 'shared')
                ->where('feed.2.source', 'mine')
                ->where('feed.2.can_delete', true));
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
