<?php

namespace Tests\Feature;

use App\Models\Itinerary;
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
}
