<?php

namespace Tests\Feature\Itineraries;

use App\Itineraries\LegReshaper;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegReshapeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('james.tracks_disk'));
    }

    /**
     * Rota com dois dias seguidos (Porto → Vilarinho → Barcelos), cada um
     * de outro autor, e uma variante do dia 2.
     *
     * @return array{0: Itinerary, 1: ItineraryTrack, 2: ItineraryTrack, 3: ItineraryTrack}
     */
    private function route(): array
    {
        $itinerary = Itinerary::factory()->create(['name' => 'Caminho']);
        $author = User::factory()->create();

        $day1 = Track::factory()->for($author)->along([[-8.6, 41.00, 100.0], [-8.6, 41.01, 150.0]])->create();
        $day2 = Track::factory()->for($author)->along([[-8.6, 41.01, 150.0], [-8.6, 41.03, 120.0]])->create();
        $variant = Track::factory()->for($author)->along([[-8.61, 41.01, 150.0], [-8.61, 41.03, 120.0]])->create();

        $a = $itinerary->addLeg($day1, name: 'Porto → Vilarinho');
        $b = $itinerary->addLeg($day2, name: 'Vilarinho → Barcelos');
        $v = $itinerary->addLeg($variant, ItineraryTrack::KIND_OPTIONAL, $b, 'Pela costa');

        return [$itinerary, $a, $b, $v];
    }

    public function test_two_consecutive_stages_become_one_with_credit_to_both_tracks(): void
    {
        [$itinerary, $a, $b, $v] = $this->route();
        $entry = $itinerary->entries()->make(['type' => 'note', 'title' => 'Fonte', 'body' => 'x', 'itinerary_track_id' => $b->id]);
        $entry->forceFill(['user_id' => $itinerary->user_id])->save();

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.legs.merge', [$itinerary, $a]))
            ->assertSessionHasNoErrors();

        $legs = $itinerary->legs()->get();
        $this->assertCount(2, $legs);
        $merged = $legs[0]->refresh();
        $this->assertSame('Porto → Barcelos', $merged->name);
        $this->assertSame(1, $merged->day);
        $this->assertNull($legs[1]->day);
        $this->assertSame($merged->id, $v->refresh()->alternative_to_id);
        $this->assertSame($merged->id, $entry->refresh()->itinerary_track_id);

        $track = Track::query()->findOrFail($merged->track_id);
        $this->assertSame($itinerary->user_id, $track->user_id);
        $this->assertEqualsWithDelta(3336, $track->distance_m, 20);
        $this->assertSame(
            [$a->track_id, $b->track_id],
            $track->segments()->orderBy('position')->pluck('source_track_id')->all(),
        );
    }

    public function test_the_last_stage_cannot_be_merged(): void
    {
        [$itinerary, , $b] = $this->route();

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.legs.merge', [$itinerary, $b]))
            ->assertSessionHasErrors('leg');

        $this->assertCount(3, $itinerary->legs()->get());
    }

    public function test_a_stage_is_split_at_the_marked_point(): void
    {
        [$itinerary, , $b] = $this->route();

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.legs.split', [$itinerary, $b]), ['lat' => 41.02, 'lon' => -8.6001])
            ->assertSessionHasNoErrors();

        $legs = $itinerary->legs()->get();
        $this->assertSame([1, 2, 3, null], $legs->pluck('day')->all());
        $this->assertSame('Vilarinho → km 1,1', $legs[1]->name);
        $this->assertSame('km 1,1 → Barcelos', $legs[2]->name);
        $this->assertSame($legs[1]->id, $legs[3]->alternative_to_id);

        $first = Track::query()->findOrFail($legs[1]->track_id);
        $second = Track::query()->findOrFail($legs[2]->track_id);
        $this->assertEqualsWithDelta(1112, $first->distance_m, 15);
        $this->assertEqualsWithDelta(1112, $second->distance_m, 15);
        $this->assertSame($b->track_id, $second->segments()->sole()->source_track_id);
    }

    public function test_a_split_needs_a_point_on_the_track_and_away_from_the_ends(): void
    {
        [$itinerary, , $b] = $this->route();
        $this->actingAs($itinerary->user);

        $this->post(route('itineraries.legs.split', [$itinerary, $b]), ['lat' => 41.02, 'lon' => -8.5])
            ->assertSessionHasErrors('leg');
        $this->post(route('itineraries.legs.split', [$itinerary, $b]), ['lat' => 41.0101, 'lon' => -8.6])
            ->assertSessionHasErrors('leg');

        $this->assertCount(3, $itinerary->legs()->get());
    }

    public function test_only_the_owner_can_reshape_stages(): void
    {
        [$itinerary, $a] = $this->route();

        $this->actingAs(User::factory()->create())
            ->post(route('itineraries.legs.merge', [$itinerary, $a]))
            ->assertForbidden();
    }

    public function test_merged_and_split_names(): void
    {
        $this->assertSame('A + B', LegReshaper::mergedName('A', 'B'));
        $this->assertSame(['Etapa (até ao km 2,0)', 'Etapa (desde o km 2,0)'], LegReshaper::splitNames('Etapa', 2.0));
    }
}
