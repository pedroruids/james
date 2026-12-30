<?php

namespace Tests\Feature\Weather;

use App\Enums\ActivityType;
use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryRecording;
use App\Models\Track;
use App\Models\User;
use App\Weather\EveningBefore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeWeather;
use Tests\TestCase;

class DayWeatherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-29 12:00:00');
        Http::preventStrayRequests();
    }

    public function test_a_track_shows_each_hour_where_you_will_be(): void
    {
        FakeWeather::forecast(['2026-12-30 11:00' => ['precipitation' => 2.4, 'precipitation_probability' => 80, 'weather_code' => 63]]);
        $track = $this->north();

        $this->weather($track, '2026-12-30', 9)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('summary.hour', 9)
            ->assertJsonPath('summary.sunrise', '07:58')
            ->assertJsonPath('summary.rain_mm', 2.4)
            ->assertJsonPath('summary.rain_chance', 80)
            ->assertJsonPath('summary.code', 63)
            ->assertJsonPath('summary.after_dark', false)
            ->assertJsonPath('hours.0.time', '09:00')
            ->assertJsonPath('hours.0.at_m', 0)
            // A chuva das 11:00 é a que cai entre as 10:00 e as 11:00.
            ->assertJsonPath('hours.1.time', '10:00')
            ->assertJsonPath('hours.1.rain_mm', 2.4)
            ->assertJsonPath('wind', null)
            ->assertJsonPath('alerts', []);

        // Só saem coordenadas arredondadas a 0,05 graus.
        Http::assertSent(function (Request $request) {
            foreach ([...explode(',', $request['latitude']), ...explode(',', $request['longitude'])] as $value) {
                $this->assertEqualsWithDelta(round((float) $value * 20) / 20, (float) $value, 1e-9);
            }

            return true;
        });
    }

    public function test_next_to_the_border_the_time_is_the_one_where_you_start(): void
    {
        // Alcoutim e Tui: as quadrículas caem do outro lado do rio, ou mudam a meio.
        FakeWeather::forecast(timezones: ['-7.45' => 'Europe/Madrid', '-8.65' => 'Europe/Lisbon', '-8.60' => 'Europe/Madrid']);
        $track = fn (array $line) => Track::factory()->along($line)->create(['distance_m' => 11000, 'elevation_gain_m' => 0]);
        $alcoutim = $track([[-7.473, 37.471, 10], [-7.52, 37.55, 10]]);
        $tui = $track([[-8.644, 42.047, 30], [-8.60, 42.14, 30]]);

        $this->weather($alcoutim, '2026-12-30')
            ->assertJsonPath('hours.0.time', '08:00')
            ->assertJsonPath('hours.1.time', '09:00')
            ->assertJsonPath('hours.2.time', '10:00')
            ->assertJsonPath('summary.sunrise', '07:58');
        $this->weather($tui, '2026-12-30')
            ->assertJsonPath('hours.0.time', '08:00')
            ->assertJsonPath('hours.1.time', '09:00')
            ->assertJsonPath('summary.sunrise', '08:58');
    }

    public function test_the_forecast_is_kept_and_a_failure_is_not_repeated(): void
    {
        FakeWeather::forecast();
        $track = $this->north();
        $this->weather($track, '2026-12-30');
        $this->weather($track, '2026-12-31');
        Http::assertSentCount(1);
    }

    public function test_without_an_answer_the_page_says_so_and_waits_before_asking_again(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['error' => true, 'reason' => 'Daily API request limit exceeded.'], 429)]);
        $track = $this->north();

        $this->weather($track, '2026-12-30')->assertOk()->assertJsonPath('status', 'unavailable');
        $this->weather($track, '2026-12-30')->assertJsonPath('status', 'unavailable');
        Http::assertSentCount(1);
    }

    public function test_the_daily_limit_is_respected(): void
    {
        config(['services.open_meteo.daily_limit' => 0]);
        Http::fake();

        $this->weather($this->north(), '2026-12-30')->assertJsonPath('status', 'unavailable');
        Http::assertNothingSent();
    }

    public function test_days_too_far_or_gone_have_no_forecast(): void
    {
        Http::fake();
        $track = $this->north();

        $this->weather($track, '2027-01-20')
            ->assertJsonPath('status', 'later')
            ->assertJsonPath('available_from', '2027-01-05');
        $this->weather($track, '2026-12-01')->assertJsonPath('status', 'past');
        $this->actingAs($track->user)->getJson(route('tracks.weather', [$track, 'dia' => 'amanhã']))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_dangers_come_out_of_the_forecast(): void
    {
        FakeWeather::forecast([
            '2026-12-30 10:00' => ['weather_code' => 95],
            '2026-12-30 11:00' => ['wind_gusts_10m' => 85],
        ]);

        $alerts = $this->weather($this->north(), '2026-12-30', 9)->json('alerts');

        $this->assertSame([['wind', 'orange', 'james'], ['thunder', 'yellow', 'james']], array_map(
            fn (array $a) => [$a['kind'], $a['level'], $a['source']], $alerts,
        ));
    }

    public function test_the_wind_on_the_bicycle(): void
    {
        // Vento norte de 30 km/h; o trilho vai para norte. Às 13h vira a favor.
        $later = [];
        for ($hour = 13; $hour <= 18; $hour++) {
            $later[sprintf('2026-12-30 %02d:00', $hour)] = ['wind_direction_10m' => 180];
        }
        FakeWeather::forecast($later, ['wind_speed_10m' => 30]);

        $wind = $this->weather($this->north(ActivityType::Road), '2026-12-30', 9)->assertOk()->json('wind');

        $this->assertSame(['head'], array_column($wind['pieces'], 'side'));
        $this->assertSame(30, $wind['pieces'][0]['speed']);
        $this->assertGreaterThan(9000, $wind['head_m']);
        $this->assertEquals(0, $wind['tail_m']);
        $this->assertSame(13, $wind['better_hour']);
        $this->assertTrue($wind['better_reversed']);
    }

    public function test_the_weather_follows_who_can_see_the_track_and_the_route(): void
    {
        FakeWeather::forecast();
        $track = Track::factory()->private()->create();
        $route = Itinerary::factory()->private()->create(['starts_on' => '2026-12-30']);

        $this->getJson(route('tracks.weather', [$track, 'dia' => '2026-12-30']))->assertForbidden();
        $this->getJson(route('itineraries.weather', $route))->assertForbidden();
    }

    public function test_each_day_of_a_route_has_its_date(): void
    {
        FakeWeather::forecast();
        $route = $this->route(['starts_on' => '2027-01-12'], 3);

        $this->getJson(route('itineraries.weather', $route))
            ->assertOk()
            ->assertJsonCount(3, 'days')
            ->assertJsonPath('days.0.date', '2027-01-12')
            ->assertJsonPath('days.0.day', 1)
            ->assertJsonPath('days.0.status', 'ok')
            ->assertJsonPath('days.2.status', 'later');

        $this->getJson(route('itineraries.weather', $this->route([], 1)))->assertJsonPath('days', []);
    }

    public function test_after_a_rest_the_next_day_is_today(): void
    {
        FakeWeather::forecast();
        $route = $this->route(['starts_on' => '2026-12-26'], 3);
        $made = Track::factory()->for($route->user)->create(['distance_m' => 10007, 'started_at' => '2026-12-26 09:00:00']);
        ItineraryRecording::query()->forceCreate([
            'itinerary_id' => $route->id, 'itinerary_track_id' => $route->stages()->firstOrFail()->id, 'track_id' => $made->id,
        ]);
        $dates = fn () => array_column($this->actingAs($route->user)->getJson(route('itineraries.weather', $route))->json('days'), 'date');

        $this->assertSame(['2026-12-26', '2026-12-29', '2026-12-30'], $dates());

        // Dias depois do fim, a rota já não está a decorrer.
        Carbon::setTestNow('2027-01-10 12:00:00');
        $this->assertSame(['2026-12-26', '2026-12-27', '2026-12-28'], $dates());
    }

    public function test_the_app_gets_the_same_weather(): void
    {
        FakeWeather::forecast();
        $track = $this->north();
        $route = $this->route(['starts_on' => '2026-12-30'], 2);
        $private = Itinerary::factory()->private()->create(['starts_on' => '2026-12-30']);

        $this->getJson("/api/tracks/{$track->id}/weather?dia=2026-12-30&hora=9")
            ->assertOk()
            ->assertJsonPath('summary.hour', 9);
        $this->getJson("/api/itineraries/{$route->slug}/weather")
            ->assertOk()
            ->assertJsonCount(2, 'days')
            ->assertJsonPath('days.1.date', '2026-12-31');
        $this->getJson("/api/itineraries/{$private->slug}/weather")->assertForbidden();
        Sanctum::actingAs($private->user);
        $this->getJson("/api/itineraries/{$private->slug}/weather")->assertOk();
    }

    public function test_the_eve_warns_once_whoever_does_the_route(): void
    {
        FakeWeather::forecast(['2026-12-30 10:00' => ['weather_code' => 95]]);
        $route = $this->route(['starts_on' => '2026-12-29', 'name' => 'Costa'], 3);
        $companion = User::factory()->create();
        $route->addMember($companion, MemberRole::Companion);
        $route->addMember($follower = User::factory()->create(), MemberRole::Viewer);

        $this->assertSame(2, app(EveningBefore::class)->send());
        $this->assertSame(0, app(EveningBefore::class)->send());
        $this->assertSame(0, $follower->notifications()->count());

        $data = $companion->notifications()->sole()->data;
        $this->assertSame('weather', $data['kind']);
        $this->assertSame('Amanhã: trovoada', $data['title']);
        $this->assertSame(2, $data['day']);

        $this->actingAs($companion)->get(route('notifications.index'))->assertOk();

        // As versões antigas da app não conhecem o tipo `weather`.
        Sanctum::actingAs($companion);
        $this->getJson('/api/notifications')
            ->assertJsonPath('data.0.kind', 'entry')
            ->assertJsonPath('data.0.alerts.0.kind', 'thunder')
            ->assertJsonPath('data.0.itinerary.name', 'Costa');
    }

    public function test_good_weather_and_finished_routes_say_nothing(): void
    {
        FakeWeather::forecast();
        $this->route(['starts_on' => '2026-12-30'], 1);

        $this->assertSame(0, app(EveningBefore::class)->send());
    }

    /**
     * 10 km para norte.
     */
    private function north(ActivityType $activity = ActivityType::Hiking): Track
    {
        return Track::factory()
            ->along([[-8.6, 41.12, 100], [-8.6, 41.165, 100], [-8.6, 41.21, 100]])
            ->create(['activity_type' => $activity, 'distance_m' => 10007, 'elevation_gain_m' => 0]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function route(array $attributes, int $days): Itinerary
    {
        $route = Itinerary::factory()->create($attributes);
        for ($i = 0; $i < $days; $i++) {
            $route->addLeg($this->north());
        }

        return $route;
    }

    /**
     * @return TestResponse<Response>
     */
    private function weather(Track $track, string $date, int $hour = 8): TestResponse
    {
        return $this->getJson(route('tracks.weather', [$track, 'dia' => $date, 'hora' => $hour]));
    }
}
