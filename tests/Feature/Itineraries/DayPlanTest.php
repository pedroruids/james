<?php

namespace Tests\Feature\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DayPlanTest extends TestCase
{
    use RefreshDatabase;

    private Itinerary $itinerary;

    /** @var list<ItineraryTrack> */
    private array $legs;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('james.tracks_disk'));
        $this->seed(PoiCategorySeeder::class);
        $this->travelTo('2027-03-01 09:00:00');

        // Três dias de ~11 km para norte, em -8.6.
        $this->itinerary = Itinerary::factory()->create([
            'name' => 'Caminho', 'activity_type' => 'hiking', 'visibility' => 'public', 'starts_on' => '2027-05-01',
        ]);
        foreach (['A → B', 'B → C', 'C → D'] as $i => $name) {
            $this->legs[] = $this->itinerary->addLeg(
                Track::factory()->along(array_map(
                    fn (int $k) => [-8.6, 41 + ($i * 100 + $k) * 0.001, 100.0],
                    range(0, 100),
                ))->create(['distance_m' => 11119.5]),
                name: $name,
            );
        }
        $this->actingAs($this->itinerary->user);
    }

    private function poi(string $category, float $lat, string $name = 'Sítio', float $lon = -8.601): Poi
    {
        return Poi::factory()->at($lat, $lon)->create([
            'name' => $name,
            'phone' => '+351 912 345 678',
            'poi_category_id' => PoiCategory::query()->where('slug', $category)->sole()->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function add(int $day, string $kind, ?Poi $poi, array $overrides = []): ItineraryStop
    {
        $this->post(route('itineraries.stops.store', $this->itinerary), [
            'leg_id' => $this->legs[$day - 1]->id, 'kind' => $kind, 'poi_id' => $poi?->id, ...$overrides,
        ])->assertSessionHasNoErrors();

        return ItineraryStop::query()->latest('id')->firstOrFail();
    }

    public function test_the_page_shows_what_is_near_the_chosen_day(): void
    {
        $this->poi('albergue', 41.19, 'Albergue');
        $this->poi('cafe', 41.12, 'Café');
        $this->poi('museu', 41.15, 'Longe', -8.5);
        $this->poi('cafe', 41.05, 'Outro dia');
        Poi::factory()->pending()->at(41.13, -8.6)->create(['name' => 'De outra pessoa']);
        Poi::factory()->pending()->at(41.14, -8.6)->create(['name' => 'Meu', 'user_id' => $this->itinerary->user_id]);

        $this->get(route('itineraries.plan', [$this->itinerary, 'dia' => 2]))->assertInertia(fn (Assert $page) => $page
            ->component('itineraries/plan')
            ->where('day', 2)
            ->where('canEdit', true)
            ->has('itinerary.legs', 3)
            ->has('stops', 0)
            ->has('nearby', 3)
            ->where('nearby.0.name', 'Café')
            ->where('nearby.0.at_m', fn ($m) => abs($m - 2224) < 10)
            ->where('nearby.1.name', 'Meu')
            ->where('nearby.1.pending', true)
            ->where('nearby.2.group', 'dormir'));
    }

    public function test_choosing_where_to_sleep_eat_and_visit(): void
    {
        $sleep = $this->add(1, 'sleep', $this->poi('albergue', 41.08, 'Albergue'));
        $eat = $this->add(1, 'eat', $this->poi('restaurante', 41.04, 'Tasca'));
        $own = $this->add(1, 'visit', null, ['name' => 'Casa da avó', 'lat' => 41.02, 'lon' => -8.6]);

        // Só dormir fica por reservar sem o pedir.
        $this->assertSame('todo', $sleep->booking);
        $this->assertNull($eat->booking);
        $this->assertNull($own->poi_id);

        // O mesmo sítio duas vezes não duplica.
        $this->add(1, 'sleep', $sleep->poi);
        $this->assertSame(3, $this->itinerary->stops()->count());

        $this->get(route('itineraries.plan', $this->itinerary))->assertInertia(fn (Assert $page) => $page
            ->where('stops.0.name', 'Casa da avó')
            ->where('stops.1.name', 'Tasca')
            ->where('stops.2.name', 'Albergue')
            ->where('stops.2.poi.phone', '+351 912 345 678')
            ->where('stops.2.to_end_m', fn ($m) => abs($m - 2224) < 10));

        $this->patch(route('itineraries.stops.update', [$this->itinerary, $sleep]), ['booking' => 'done', 'note' => 'Cama 4'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['done', 'Cama 4'], [$sleep->refresh()->booking, $sleep->note]);

        $this->delete(route('itineraries.stops.destroy', [$this->itinerary, $eat]));
        $this->assertSame(2, $this->itinerary->stops()->count());
    }

    public function test_a_place_without_a_location_can_be_put_on_the_map_later(): void
    {
        $own = $this->add(1, 'visit', null, ['name' => 'Parque de merendas']);
        $poi = $this->add(1, 'eat', $this->poi('cafe', 41.04, 'Café'));
        $gpx = "/rotas/{$this->itinerary->slug}/tracks/{$this->legs[0]->id}/percurso.gpx";
        $this->assertStringNotContainsString('Parque de merendas', $this->get($gpx)->getContent());

        foreach ([$own, $poi] as $stop) {
            $this->patch(route('itineraries.stops.update', [$this->itinerary, $stop]), ['lat' => 41.06, 'lon' => -8.601])
                ->assertSessionHasNoErrors();
        }

        // O sítio da base fica onde a ficha diz; o outro passa a ter local e a ir para o aparelho.
        $this->get(route('itineraries.plan', $this->itinerary))->assertInertia(fn (Assert $page) => $page
            ->where('stops.0.name', 'Café')->where('stops.0.lat', 41.04)
            ->where('stops.1.name', 'Parque de merendas')->where('stops.1.lat', 41.06));
        $this->assertStringContainsString('Parque de merendas', $this->get($gpx)->getContent());

        $this->patch(route('itineraries.stops.update', [$this->itinerary, $own]), ['lat' => 41.06])->assertSessionHasErrors('lon');
    }

    public function test_the_plan_is_only_for_the_owner_and_the_guests(): void
    {
        $stop = $this->add(1, 'sleep', $this->poi('albergue', 41.09));
        $other = Itinerary::factory()->create();
        $guest = User::factory()->create();
        $this->itinerary->addMember($guest, MemberRole::Editor);

        // Uma paragem de outra rota não se alcança por aqui.
        $this->actingAs($other->user)->patch(route('itineraries.stops.update', [$other, $stop]), ['note' => 'x'])->assertNotFound();

        // A rota é pública, mas onde se dorme não.
        $this->get(route('itineraries.plan', $this->itinerary))->assertForbidden();
        $this->get(route('itineraries.plan.calendar', $this->itinerary))->assertForbidden();
        $this->get(route('itineraries.show', $this->itinerary))->assertInertia(fn (Assert $page) => $page->where('stops', null));

        $this->actingAs($guest)->get(route('itineraries.plan', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('canEdit', false)->has('stops', 1));
        $this->get(route('itineraries.show', $this->itinerary))->assertInertia(fn (Assert $page) => $page->has('stops', 1));
        $this->delete(route('itineraries.stops.destroy', [$this->itinerary, $stop]))->assertForbidden();
    }

    public function test_the_reminder_arrives_once_on_the_chosen_day(): void
    {
        $user = $this->itinerary->user;
        $stop = $this->add(2, 'sleep', $this->poi('albergue', 41.2, 'Albergue'), ['remind_on' => '2027-04-01']);
        $booked = $this->add(1, 'sleep', $this->poi('albergue', 41.1, 'Outro'), ['remind_on' => '2027-04-01', 'booking' => 'done']);

        $this->artisan('james:lembretes')->assertSuccessful();
        $this->assertSame(0, $user->notifications()->count());

        $this->travelTo('2027-04-01 09:00:00');
        $this->artisan('james:lembretes');
        $this->artisan('james:lembretes');

        $notice = $user->notifications()->sole();
        $this->assertSame('booking', $notice->data['kind']);
        $this->assertSame('Albergue', $notice->data['title']);
        $this->assertSame('Dia 2, 2 de maio', $notice->data['excerpt']);
        $this->assertNull($booked->refresh()->reminded_at);
        $this->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page
            ->where('notifications.data.0.url', route('itineraries.plan', [$this->itinerary, 'dia' => 2])));

        // Outra data volta a avisar.
        $this->patch(route('itineraries.stops.update', [$this->itinerary, $stop]), ['remind_on' => '2027-04-10']);
        $this->travelTo('2027-04-10 09:00:00');
        $this->artisan('james:lembretes');
        $this->assertSame(2, $user->notifications()->count());

        $this->patch(route('itineraries.stops.update', [$this->itinerary, $stop]), ['remind_on' => '2027-04-09'])
            ->assertSessionHasErrors('remind_on');
    }

    public function test_reminders_move_with_the_start_of_the_route(): void
    {
        $stop = $this->add(1, 'sleep', $this->poi('albergue', 41.1), ['remind_on' => '2027-04-01']);

        $this->itinerary->update(['starts_on' => '2027-05-11']);
        $this->assertSame('2027-04-11', $stop->refresh()->remind_on?->toDateString());

        $this->itinerary->update(['starts_on' => '2027-05-08']);
        $this->assertSame('2027-04-08', $stop->refresh()->remind_on?->toDateString());
    }

    public function test_the_day_can_end_where_one_sleeps(): void
    {
        $sleep = $this->add(1, 'sleep', $this->poi('albergue', 41.08, 'Albergue'));
        // Com o dia 1 mais curto, o almoço passa para o dia 2.
        $lunch = $this->add(1, 'eat', $this->poi('cafe', 41.095, 'Café'));

        $this->post(route('itineraries.stops.end-day', [$this->itinerary, $sleep]))->assertSessionHasNoErrors();

        $stages = $this->itinerary->stages()->with('track')->get();
        $this->assertSame(['A → Albergue', 'Albergue → C', 'C → D'], $stages->pluck('name')->all());
        $this->assertEqualsWithDelta(80 * 111.195, $stages[0]->track->distance_m, 20);
        $this->assertSame($stages[0]->id, $sleep->refresh()->itinerary_track_id);
        $this->assertSame($stages[1]->id, $lunch->refresh()->itinerary_track_id);

        $last = $this->add(3, 'sleep', $this->poi('albergue', 41.29));
        $this->post(route('itineraries.stops.end-day', [$this->itinerary, $last]))->assertSessionHasErrors('stop');
    }

    public function test_another_place_to_sleep_goes_to_the_day_that_passes_there(): void
    {
        $chosen = $this->add(1, 'sleep', $this->poi('albergue', 41.04, 'Albergue'));
        // Fica a 5,5 km do novo fim do dia 1, mas já é o dia 2 que lá passa.
        $other = $this->add(1, 'sleep', $this->poi('albergue', 41.09, 'Outro'));

        $this->post(route('itineraries.stops.end-day', [$this->itinerary, $chosen]))->assertSessionHasNoErrors();

        $stages = $this->itinerary->stages()->get();
        $this->assertSame($stages[0]->id, $chosen->refresh()->itinerary_track_id);
        $this->assertSame($stages[1]->id, $other->refresh()->itinerary_track_id);
    }

    public function test_stops_follow_the_stages_when_these_are_joined_or_removed(): void
    {
        $sleep = $this->add(2, 'sleep', $this->poi('albergue', 41.2));
        $visit = $this->add(2, 'visit', $this->poi('igreja', 41.15));

        $this->post(route('itineraries.legs.merge', [$this->itinerary, $this->legs[0]]))->assertSessionHasNoErrors();
        $this->assertSame($this->legs[0]->id, $sleep->refresh()->itinerary_track_id);
        $this->assertSame($this->legs[0]->id, $visit->refresh()->itinerary_track_id);

        $this->delete(route('itineraries.legs.destroy', [$this->itinerary, $this->legs[0]]));
        // A igreja fica a 5,5 km do que sobra: sem dia, mas não se perde.
        $this->assertNull($visit->refresh()->itinerary_track_id);
        $this->get(route('itineraries.plan', $this->itinerary))->assertOk();
    }

    public function test_sleeping_places_chosen_in_the_stages_page_enter_the_plan(): void
    {
        $poi = $this->poi('albergue', 41.12, 'Albergue Novo');
        $this->put(route('itineraries.stages.update', $this->itinerary), [
            'version' => $this->itinerary->stages()->pluck('track_id')->implode('-'),
            'start_name' => 'A',
            'end_name' => 'D',
            'cuts' => [
                ['distance_m' => 120 * 111.195, 'name' => 'Albergue Novo', 'poi_id' => $poi->id],
                ['distance_m' => 200 * 111.195, 'name' => 'C', 'poi_id' => null],
            ],
        ])->assertSessionHasNoErrors();

        $stop = $this->itinerary->stops()->sole();
        $this->assertSame($poi->id, $stop->poi_id);
        $this->assertSame('todo', $stop->booking);
        $this->assertSame(1, $stop->leg?->day);
    }

    public function test_the_calendar_has_the_nights_and_the_reminders(): void
    {
        $this->add(2, 'sleep', $this->poi('albergue', 41.2, 'Casa; Açores, Lda'), ['remind_on' => '2027-04-01']);
        $this->add(2, 'eat', $this->poi('cafe', 41.15));

        $ics = (string) $this->get(route('itineraries.plan.calendar', $this->itinerary))
            ->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();

        $this->assertSame(2, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270401\r\n", $ics);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270502\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:Reservar: Casa\\; Açores\\, Lda', $ics);
        $this->assertSame(1, substr_count($ics, 'BEGIN:VALARM'));
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
    }
}
