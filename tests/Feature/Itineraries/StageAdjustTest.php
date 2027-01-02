<?php

namespace Tests\Feature\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StageAdjustTest extends TestCase
{
    use RefreshDatabase;

    /** Metros entre dois pontos da linha (0,001° de latitude). */
    private const STEP = 111.195;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('james.tracks_disk'));
    }

    /** Trilho para norte, do ponto $from ao ponto $to (um a cada ~111 m). */
    private function track(int $from, int $to, float $lon = -8.6): Track
    {
        return Track::factory()->along(array_map(
            fn (int $i) => [$lon, 41 + $i * 0.001, 100.0 + $i],
            range($from, $to),
        ))->create(['distance_m' => ($to - $from) * self::STEP, 'elevation_gain_m' => $to - $from]);
    }

    /**
     * Três dias de ~11 km, com uma variante do dia 2.
     *
     * @return array{0: Itinerary, 1: list<ItineraryTrack>}
     */
    private function route(): array
    {
        $itinerary = Itinerary::factory()->create(['name' => 'Caminho', 'activity_type' => 'hiking']);
        $a = $itinerary->addLeg($this->track(0, 100), name: 'Porto → Vila');
        $b = $itinerary->addLeg($this->track(100, 200), name: 'Vila → Serra');
        $v = $itinerary->addLeg($this->track(100, 200, -8.61), ItineraryTrack::KIND_OPTIONAL, $b, 'Pela costa');
        $c = $itinerary->addLeg($this->track(200, 300), name: 'Serra → Chaves');

        return [$itinerary, [$a, $b, $v, $c]];
    }

    /**
     * @param  list<array{0: float, 1: string}>  $cuts  [ponto da linha, nome]
     * @param  array<string, mixed>  $overrides
     */
    private function save(Itinerary $itinerary, array $cuts, array $overrides = []): TestResponse
    {
        return $this->actingAs($itinerary->user)->put(route('itineraries.stages.update', $itinerary), [
            'version' => $itinerary->stages()->pluck('track_id')->implode('-'),
            'start_name' => 'Porto',
            'end_name' => 'Chaves',
            'cuts' => array_map(fn (array $c) => ['distance_m' => $c[0] * self::STEP, 'name' => $c[1]], $cuts),
            ...$overrides,
        ]);
    }

    public function test_the_page_starts_with_the_current_stages_and_can_suggest_other_days(): void
    {
        [$itinerary] = $this->route();
        Poi::factory()->at(41.15, -8.601)->create(['name' => 'Albergue']);

        $this->actingAs($itinerary->user)
            ->get(route('itineraries.stages.edit', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->component('itineraries/stages')
                ->where('itinerary.start_name', 'Porto')
                ->where('itinerary.end_name', 'Chaves')
                ->where('plan.days', 3)
                ->where('plan.cuts.0.name', 'Vila')
                ->where('plan.cuts.1.name', 'Serra')
                ->where('plan.cuts.0.fixed', false)
                ->where('canReplan', true)
                ->has('lodgings', 1)
                ->where('lodgings.0.distance_m', fn ($m) => abs($m - 150 * self::STEP) < 20));

        $this->get(route('itineraries.stages.edit', [$itinerary, 'dias' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('plan.cuts', 1)->where('plan.cuts.0.name', 'Albergue'));
    }

    public function test_moving_the_end_of_a_day_changes_only_the_two_days_around_it(): void
    {
        [$itinerary, [$a, $b, $v, $c]] = $this->route();
        $sources = [$a->track_id, $b->track_id, $c->track_id];

        $this->save($itinerary, [[120, 'Albergue'], [200, 'Serra']])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('itineraries.edit', $itinerary));

        $legs = $itinerary->legs()->with('track.segments')->get();
        $this->assertSame([$a->id, $b->id, $v->id, $c->id], $legs->pluck('id')->all());
        $this->assertSame([1, 2, null, 3], $legs->pluck('day')->all());
        $this->assertSame(['Porto → Albergue', 'Albergue → Serra', 'Pela costa', 'Serra → Chaves'], $legs->pluck('name')->all());
        $this->assertEqualsWithDelta(120 * self::STEP, $legs[0]->track->distance_m, 5);
        $this->assertEqualsWithDelta(80 * self::STEP, $legs[1]->track->distance_m, 5);

        // O dia 1 passou a ter um bocado do trilho do dia 2: crédito aos dois.
        $this->assertSame([$sources[0], $sources[1]], $legs[0]->track->segments->pluck('source_track_id')->all());
        // O dia 3 não mudou: o mesmo trilho.
        $this->assertSame($sources[2], $legs[3]->track_id);
        $this->assertSame($b->id, $v->refresh()->alternative_to_id);
    }

    public function test_renaming_a_place_does_not_create_tracks(): void
    {
        [$itinerary] = $this->route();
        $tracks = Track::query()->count();

        $this->save($itinerary, [[100, 'Vila Nova'], [200, 'Serra']])->assertSessionHasNoErrors();

        $this->assertSame($tracks, Track::query()->count());
        $this->assertSame(
            ['Porto → Vila Nova', 'Vila Nova → Serra', 'Serra → Chaves'],
            $itinerary->stages()->pluck('name')->all(),
        );
    }

    public function test_a_custom_stage_name_stays_while_the_stage_does_not_change(): void
    {
        [$itinerary, [$a, , , $c]] = $this->route();
        $c->update(['name' => 'A grande subida']);

        $this->save($itinerary, [[80, 'Rio'], [200, 'Serra']], ['end_name' => 'Fim'])->assertSessionHasNoErrors();

        $this->assertSame('A grande subida', $c->refresh()->name);
        $this->assertSame('Porto → Rio', $a->refresh()->name);
    }

    public function test_fewer_days_keep_the_feed_and_the_variants(): void
    {
        [$itinerary, [$a, $b, $v, $c]] = $this->route();
        $entry = $itinerary->entries()->make(['type' => 'note', 'title' => 'Fonte', 'itinerary_track_id' => $b->id]);
        $entry->forceFill(['user_id' => $itinerary->user_id])->save();

        $this->save($itinerary, [[180, 'Meio']])->assertSessionHasNoErrors();

        // O dia 2 desapareceu; o meio dele ficou no dia 1.
        $this->assertModelMissing($b);
        $this->assertSame([$a->id, $v->id, $c->id], $itinerary->legs()->pluck('id')->all());
        $this->assertSame($a->id, $entry->refresh()->itinerary_track_id);
        $this->assertSame($a->id, $v->refresh()->alternative_to_id);
        $this->assertEqualsWithDelta(300 * self::STEP, $itinerary->stages()->with('track')->get()->sum('track.distance_m'), 10);
    }

    public function test_more_days_add_stages_in_order(): void
    {
        [$itinerary, [, , $v]] = $this->route();

        $this->save($itinerary, [[50, 'A'], [100, 'Vila'], [150, 'B'], [200, 'Serra']])->assertSessionHasNoErrors();

        $legs = $itinerary->legs()->with('track')->get();
        $this->assertSame([1, 2, 3, null, 4, 5], $legs->pluck('day')->all());
        $this->assertSame($v->id, $legs[3]->id);
        $this->assertSame(range(1, 6), $legs->pluck('position')->all());
        $this->assertEqualsWithDelta(50 * self::STEP, $legs[1]->track->distance_m, 5);
    }

    public function test_a_jump_between_stages_keeps_that_end_in_place(): void
    {
        $itinerary = Itinerary::factory()->create(['activity_type' => 'hiking']);
        $itinerary->addLeg($this->track(0, 100), name: 'A → B');
        $itinerary->addLeg($this->track(200, 300), name: 'C → D');

        $this->actingAs($itinerary->user)
            ->get(route('itineraries.stages.edit', [$itinerary, 'dias' => 5]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canReplan', false)
                ->has('plan.cuts', 1)
                ->where('plan.cuts.0.fixed', true));

        $this->save($itinerary, [[120, 'X']])->assertSessionHasErrors('cuts');
        $this->save($itinerary, [[50, 'X'], [100, 'B']])->assertSessionHasNoErrors();
        $this->assertSame(3, $itinerary->stages()->count());
    }

    public function test_stale_pages_short_stages_and_other_people_are_refused(): void
    {
        [$itinerary] = $this->route();

        $this->save($itinerary, [[120, 'X']], ['version' => '1-2-3'])->assertSessionHasErrors('cuts');
        $this->save($itinerary, [[120, 'X'], [122, 'Y']])->assertSessionHasErrors('cuts');
        $this->save($itinerary, [[200, 'X'], [100, 'Y']])->assertSessionHasErrors('cuts');
        $this->assertSame(4, $itinerary->legs()->count());

        $this->actingAs(User::factory()->create());
        $this->get(route('itineraries.stages.edit', $itinerary))->assertForbidden();
        $this->put(route('itineraries.stages.update', $itinerary))->assertForbidden();
    }

    public function test_a_route_without_stages_goes_back_to_the_planner(): void
    {
        $itinerary = Itinerary::factory()->create();

        $this->actingAs($itinerary->user)
            ->get(route('itineraries.stages.edit', $itinerary))
            ->assertRedirect(route('itineraries.edit', $itinerary));
    }

    public function test_the_electric_bike_is_kept_and_only_shown_to_who_rides_along(): void
    {
        [$itinerary] = $this->route();
        $itinerary->update(['activity_type' => 'gravel']);
        $tracks = $itinerary->stages()->pluck('track_id')->all();
        $cuts = [[100, 'Vila'], [200, 'Serra']];
        $ebike = ['battery_wh' => 625, 'assist' => 'eco'];

        $this->save($itinerary, $cuts, ['ebike' => $ebike])->assertSessionHasNoErrors();
        $this->assertSame($tracks, $itinerary->stages()->pluck('track_id')->all());

        $this->get(route('itineraries.stages.edit', $itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('ebike', $ebike)->where('lastEbike', $ebike));
        $this->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('ebike', $ebike));
        $this->actingAs(User::factory()->create())->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('ebike', null));

        // Sem falar na bicicleta, fica a que estava; null tira-a.
        $this->save($itinerary, $cuts)->assertSessionHasNoErrors();
        $this->assertSame(625, $itinerary->refresh()->battery_wh);
        $this->save($itinerary, $cuts, ['ebike' => null])->assertSessionHasNoErrors();
        $this->assertNull($itinerary->refresh()->battery_wh);
    }

    public function test_the_battery_has_to_make_sense(): void
    {
        [$itinerary] = $this->route();

        $this->save($itinerary, [[100, 'Vila']], ['ebike' => ['battery_wh' => 5, 'assist' => 'max']])
            ->assertSessionHasErrors(['ebike.battery_wh', 'ebike.assist']);
        $this->assertSame(3, $itinerary->stages()->count());
    }
}
