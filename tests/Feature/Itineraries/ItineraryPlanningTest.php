<?php

namespace Tests\Feature\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ItineraryPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_creates_an_itinerary_and_goes_to_the_planner(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('itineraries.store'), [
            'name' => 'Caminho Português Central',
            'activity_type' => 'pilgrimage',
            'visibility' => 'public',
        ]);

        $itinerary = Itinerary::sole();
        $this->assertSame('caminho-portugues-central', $itinerary->slug);
        $this->assertSame($user->id, $itinerary->user_id);
        $response->assertRedirect(route('itineraries.edit', $itinerary));
    }

    public function test_an_itinerary_starts_with_the_tracks_chosen_in_the_list(): void
    {
        $user = User::factory()->create();
        $first = Track::factory()->create();
        $second = Track::factory()->for($user)->private()->create();
        $foreign = Track::factory()->private()->create();

        // Pela ordem em que foram escolhidos, sem os que a pessoa não pode ver.
        $this->actingAs($user)
            ->get(route('itineraries.create', ['trilhos' => "{$second->id},{$foreign->id},{$first->id},x"]))
            ->assertInertia(fn ($page) => $page
                ->has('tracks', 2)
                ->where('tracks.0.id', $second->id)
                ->where('tracks.0.visibility', 'private')
                ->where('tracks.1.id', $first->id));

        $data = ['name' => 'Fim de semana', 'activity_type' => 'mtb', 'visibility' => 'private'];

        $this->post(route('itineraries.store'), [...$data, 'tracks' => [$first->id, $foreign->id]])
            ->assertSessionHasErrors('tracks');
        $this->assertSame(0, Itinerary::count());

        $this->post(route('itineraries.store'), [...$data, 'tracks' => [$second->id, $first->id]])
            ->assertSessionHasNoErrors();

        $legs = Itinerary::sole()->legs()->get();
        $this->assertSame([$second->id, $first->id], $legs->pluck('track_id')->all());
        $this->assertSame([1, 2], $legs->pluck('day')->all());
        $this->assertSame(['stage', 'stage'], $legs->pluck('kind')->all());
    }

    public function test_slugs_are_unique_and_avoid_reserved_words(): void
    {
        $user = User::factory()->create();

        $a = $user->itineraries()->create(['name' => 'Gerês', 'activity_type' => 'mtb', 'visibility' => 'public']);
        $b = $user->itineraries()->create(['name' => 'Gerês', 'activity_type' => 'mtb', 'visibility' => 'public']);
        $c = $user->itineraries()->create(['name' => 'Criar', 'activity_type' => 'mtb', 'visibility' => 'public']);

        $this->assertSame(['geres', 'geres-2', 'criar-2'], [$a->slug, $b->slug, $c->slug]);
    }

    public function test_stages_are_numbered_as_days_and_optional_tracks_are_not(): void
    {
        $itinerary = Itinerary::factory()->create();
        $owner = $itinerary->user;

        $day1 = Track::factory()->for($owner)->create();
        $day2 = Track::factory()->for($owner)->create();
        $variant = Track::factory()->for($owner)->create();

        $this->actingAs($owner);
        $this->post(route('itineraries.legs.store', $itinerary), ['track_id' => $day1->id, 'kind' => 'stage'])->assertSessionHasNoErrors();
        $this->post(route('itineraries.legs.store', $itinerary), ['track_id' => $day2->id, 'kind' => 'stage'])->assertSessionHasNoErrors();

        $stage2 = $itinerary->legs()->where('track_id', $day2->id)->sole();
        $this->post(route('itineraries.legs.store', $itinerary), [
            'track_id' => $variant->id,
            'kind' => 'optional',
            'alternative_to_id' => $stage2->id,
        ])->assertSessionHasNoErrors();

        $legs = $itinerary->legs()->get();
        $this->assertSame([1, 2, 3], $legs->pluck('position')->all());
        $this->assertSame([1, 2, null], $legs->pluck('day')->all());
        $this->assertSame($stage2->id, $legs[2]->alternative_to_id);

        // Mover o dia 2 para cima troca os dias.
        $this->patch(route('itineraries.legs.update', [$itinerary, $stage2]), ['move' => 'up']);
        $this->assertSame([$day2->id, $day1->id, $variant->id], $itinerary->legs()->pluck('track_id')->all());
        $this->assertSame(1, $stage2->refresh()->day);

        // Apagar uma etapa renumera o resto.
        $this->delete(route('itineraries.legs.destroy', [$itinerary, $stage2]));
        $this->assertSame([1, null], $itinerary->legs()->pluck('day')->all());
        $this->assertNull($itinerary->legs()->where('kind', 'optional')->sole()->alternative_to_id);
    }

    public function test_a_new_gpx_can_be_uploaded_straight_into_the_itinerary(): void
    {
        Storage::fake('local');
        $itinerary = Itinerary::factory()->private()->create();

        $this->actingAs($itinerary->user)->post(route('itineraries.legs.store', $itinerary), [
            'file' => UploadedFile::fake()->createWithContent('etapa.gpx', file_get_contents(base_path('tests/Fixtures/porto-vilarinho.gpx'))),
            'kind' => 'stage',
        ])->assertSessionHasNoErrors();

        $track = Track::sole();
        $this->assertSame('private', $track->visibility->value);
        $this->assertSame('pilgrimage', $track->activity_type->value);
        $this->assertSame($track->id, $itinerary->legs()->sole()->track_id);
    }

    public function test_private_tracks_of_others_cannot_be_reused(): void
    {
        $itinerary = Itinerary::factory()->create();
        $foreign = Track::factory()->private()->create();
        $public = Track::factory()->create();

        $this->actingAs($itinerary->user);
        $this->post(route('itineraries.legs.store', $itinerary), ['track_id' => $foreign->id, 'kind' => 'stage'])
            ->assertSessionHasErrors('track_id');
        $this->post(route('itineraries.legs.store', $itinerary), ['track_id' => $public->id, 'kind' => 'stage'])
            ->assertSessionHasNoErrors();
    }

    public function test_an_optional_track_must_point_to_a_stage_of_the_same_itinerary(): void
    {
        $itinerary = Itinerary::factory()->create();
        $other = Itinerary::factory()->create();
        $track = Track::factory()->create();
        $foreignStage = $other->addLeg($track);

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.legs.store', $itinerary), [
                'track_id' => $track->id,
                'kind' => 'optional',
                'alternative_to_id' => $foreignStage->id,
            ])
            ->assertSessionHasErrors('alternative_to_id');

        $this->assertSame(0, $itinerary->legs()->count());
    }

    public function test_only_the_owner_can_plan(): void
    {
        $itinerary = Itinerary::factory()->create();
        $track = Track::factory()->create();
        $leg = $itinerary->addLeg($track);
        $stranger = User::factory()->create();

        $this->actingAs($stranger);
        $this->get(route('itineraries.edit', $itinerary))->assertForbidden();
        $this->post(route('itineraries.legs.store', $itinerary), ['track_id' => $track->id, 'kind' => 'stage'])->assertForbidden();
        $this->patch(route('itineraries.legs.update', [$itinerary, $leg]), ['move' => 'down'])->assertForbidden();
        $this->delete(route('itineraries.legs.destroy', [$itinerary, $leg]))->assertForbidden();
        $this->delete(route('itineraries.destroy', $itinerary))->assertForbidden();
    }

    public function test_a_leg_from_another_itinerary_is_not_found(): void
    {
        $itinerary = Itinerary::factory()->create();
        $other = Itinerary::factory()->for($itinerary->user)->create();
        $leg = $other->addLeg(Track::factory()->create());

        $this->actingAs($itinerary->user)
            ->delete(route('itineraries.legs.destroy', [$itinerary, $leg]))
            ->assertNotFound();
    }

    public function test_deleting_an_itinerary_keeps_its_tracks(): void
    {
        $itinerary = Itinerary::factory()->create();
        $track = Track::factory()->create();
        $itinerary->addLeg($track);

        $this->actingAs($itinerary->user)
            ->delete(route('itineraries.destroy', $itinerary))
            ->assertRedirect(route('library', ['ver' => 'rotas']));

        $this->assertModelMissing($itinerary);
        $this->assertModelExists($track);
        $this->assertSame(0, ItineraryTrack::count());
    }
}
