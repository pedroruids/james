<?php

namespace Tests\Feature;

use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExploreTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_caminho_appears_once_and_not_stage_by_stage(): void
    {
        $caminho = Caminho::forceCreate(['slug' => 'costa', 'name' => 'Caminho da Costa', 'starts_at' => 'Porto', 'ends_at' => 'Santiago', 'summary' => 'Pela costa.', 'story' => [], 'guide' => [], 'position' => 1]);
        $plan = Itinerary::factory()->create(['name' => 'Costa a pé', 'mode' => 'foot']);
        $plan->forceFill(['caminho_id' => $caminho->id])->save();
        $plan->addLeg(Track::factory()->create(['name' => 'Porto a Vila do Conde']));
        $plan->addLeg(Track::factory()->create(['name' => 'Vila do Conde a Esposende']));
        Track::factory()->create(['name' => 'Volta à serra']);

        $this->get(route('explore'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('explore')
                ->where('q', null)
                ->where('caminhos.total', 1)
                ->where('itineraries.total', 0)
                ->where('tracks.total', 1)
                ->where('tracks.data.0.name', 'Volta à serra')
                ->where('places', null)
                ->has('starts', 2)
                ->where('starts.0.id', -$caminho->id)
                ->where('starts.0.slug', 'costa'));
    }

    public function test_one_search_finds_routes_tracks_and_places(): void
    {
        Itinerary::factory()->create(['name' => 'Fim de semana no Gerês']);
        Itinerary::factory()->private()->create(['name' => 'Gerês em segredo']);
        Itinerary::factory()->create(['name' => 'Arrábida']);
        Track::factory()->create(['name' => 'Trilho do Geres']);
        Track::factory()->private()->create(['name' => 'Gerês só meu']);
        Poi::factory()->create(['name' => 'Café do Gerês']);

        $this->get(route('explore', ['q' => ' gerês ']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('q', 'gerês')
                ->where('itineraries.total', 1)
                ->where('itineraries.data.0.name', 'Fim de semana no Gerês')
                ->where('tracks.total', 1)
                ->where('places.total', 1)
                ->where('places.data.0.name', 'Café do Gerês'));

        $this->get(route('itineraries.index', ['q' => 'geres']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('q', 'geres')
                ->has('itineraries.data', 1));
    }

    public function test_only_who_has_an_account_creates(): void
    {
        $this->get(route('create'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('create'))
            ->assertInertia(fn (Assert $page) => $page->component('create'));
    }
}
