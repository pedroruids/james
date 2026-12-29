<?php

namespace Tests\Feature\Weather;

use App\Models\User;
use App\Weather\Climates;
use App\Weather\Wind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RainAndClimateTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_hears_about_the_rain_ahead(): void
    {
        Carbon::setTestNow('2026-12-29 12:05:00');
        Http::preventStrayRequests();
        // Seco onde se está; no segundo sítio chove a partir das 12:45.
        $slots = array_map(fn (int $i) => Carbon::parse('2026-12-29 12:00:00')->getTimestamp() + $i * 900, range(0, 19));
        $place = fn (array $rain) => ['minutely_15' => [
            'time' => $slots, 'precipitation' => $rain, 'weather_code' => array_fill(0, 20, 3),
        ]];
        Http::fake(['api.open-meteo.com/*' => Http::response([
            $place(array_fill(0, 20, 0)),
            $place(array_map(fn (int $i) => $i >= 4 && $i <= 6 ? 3.0 : 0, range(0, 19))),
        ])]);

        $points = ['points' => [
            ['lat' => 41.15, 'lon' => -8.61, 'in_min' => 0],
            ['lat' => 41.25, 'lon' => -8.61, 'in_min' => 60],
        ]];
        $this->postJson('/api/weather/rain', $points)->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/weather/rain', $points)
            ->assertOk()
            ->assertJsonPath('data.known', true)
            ->assertJsonPath('data.starts_in_min', 45)
            ->assertJsonPath('data.ends_in_min', 90)
            ->assertJsonPath('data.heavy', true)
            ->assertJsonPath('data.thunder', false);
        Http::assertSent(fn (Request $r) => $r['latitude'] === '41.15,41.25' && $r['longitude'] === '-8.60,-8.60');

        $this->postJson('/api/weather/rain', ['points' => []])->assertUnprocessable();
    }

    public function test_the_usual_weather_of_each_month(): void
    {
        $days = ['time' => [], 'temperature_2m_max' => [], 'temperature_2m_min' => [], 'precipitation_sum' => []];
        foreach ([2024, 2025] as $year) {
            foreach (['01' => [10, -1, 4], '08' => [32, 18, 0]] as $month => [$max, $min, $rain]) {
                for ($day = 1; $day <= 31; $day++) {
                    $days['time'][] = sprintf('%d-%s-%02d', $year, $month, $day);
                    $days['temperature_2m_max'][] = $max;
                    $days['temperature_2m_min'][] = $min;
                    $days['precipitation_sum'][] = $rain;
                }
            }
        }

        $months = Climates::months($days);

        $this->assertCount(12, $months);
        $this->assertEquals(['temp_max' => 10, 'temp_min' => -1, 'rain_mm' => 124, 'rain_days' => 31, 'hot_days' => 0, 'frost_days' => 31], $months[0]);
        $this->assertEquals(['temp_max' => 32, 'temp_min' => 18, 'rain_mm' => 0, 'rain_days' => 0, 'hot_days' => 31, 'frost_days' => 0], $months[7]);
    }

    public function test_the_side_of_the_wind(): void
    {
        $this->assertSame('head', Wind::side(20, 350, 10));
        $this->assertSame('tail', Wind::side(20, 180, 10));
        $this->assertSame('side', Wind::side(20, 270, 0));
        $this->assertSame('calm', Wind::side(5, 0, 0));
    }
}
