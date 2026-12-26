<?php

namespace Tests\Unit\Tracks;

use App\Enums\TravelMode;
use App\Itineraries\StagePlanner;
use App\Tracks\TrackPoint;
use App\Tracks\TrackProfile;
use App\Tracks\TrackStatistics;
use PHPUnit\Framework\TestCase;

class TrackProfileTest extends TestCase
{
    /**
     * Um ponto a cada ~111 m para norte; a partir de $climbFrom sobe 10 m por ponto.
     *
     * @return non-empty-list<TrackPoint>
     */
    private function points(int $count, ?int $climbFrom = null): array
    {
        $points = [];
        for ($i = 0; $i <= $count; $i++) {
            $up = $climbFrom === null ? 0 : max(0, $i - $climbFrom) * 10;
            $points[] = new TrackPoint(lat: 41 + $i * 0.001, lon: -8.6, elevation: 100.0 + $up);
        }

        return $points;
    }

    public function test_totals_match_the_track_statistics(): void
    {
        $points = $this->points(200, 100);
        $profile = TrackProfile::fromPoints($points);
        $stats = TrackStatistics::fromPoints($points);

        $this->assertEqualsWithDelta($stats->distanceM, $profile->distanceM(), 0.1);
        $this->assertEqualsWithDelta($stats->elevationGainM, $profile->gainM(), 0.1);
        $this->assertSame(0.0, $profile->gainAt($profile->distanceM() / 2 - 10));
    }

    public function test_metres_and_line_fractions_are_not_the_same_when_the_direction_changes(): void
    {
        // Um grau de longitude é mais curto em metros do que um de latitude.
        $profile = TrackProfile::fromPoints([
            new TrackPoint(lat: 41.0, lon: -8.6),
            new TrackPoint(lat: 41.1, lon: -8.6),
            new TrackPoint(lat: 41.1, lon: -8.5),
        ]);
        $corner = 11119.5;

        $this->assertEqualsWithDelta(0.5, $profile->fractionAt($corner), 0.001);
        $this->assertEqualsWithDelta($corner, $profile->distanceAtFraction(0.5), 1);
        $this->assertLessThan(0.49, $profile->fractionAt($profile->distanceM() / 2));
    }

    public function test_samples_keep_the_ends_and_the_real_distance(): void
    {
        $profile = TrackProfile::fromPoints($this->points(1000));
        $samples = $profile->sampled(100);

        $this->assertLessThanOrEqual(102, count($samples));
        $this->assertSame(0.0, $samples[0][3]);
        $this->assertEqualsWithDelta($profile->distanceM(), $samples[count($samples) - 1][3], 0.1);
    }

    public function test_days_have_the_same_effort_so_the_climb_gets_fewer_kilometres(): void
    {
        $profile = TrackProfile::fromPoints($this->points(900, 450));
        $cuts = (new StagePlanner)->cuts($profile, TravelMode::Foot, 4);
        $ends = [0.0, ...array_column($cuts, 'distance_m'), $profile->distanceM()];
        $minutes = [];

        for ($i = 1; $i < count($ends); $i++) {
            $minutes[] = TravelMode::Foot->minutes(
                $ends[$i] - $ends[$i - 1],
                $profile->gainAt($ends[$i]) - $profile->gainAt($ends[$i - 1]),
            );
        }

        $this->assertCount(3, $cuts);
        $this->assertLessThan(3, max($minutes) - min($minutes));
        $this->assertGreaterThan($ends[4] - $ends[3], $ends[1] - $ends[0]);
    }

    public function test_a_bicycle_needs_fewer_days_than_walking(): void
    {
        $profile = TrackProfile::fromPoints($this->points(2160)); // ~240 km

        $planner = new StagePlanner;
        $this->assertSame(9, $planner->suggestedDays($profile, TravelMode::Foot));
        $this->assertSame(3, $planner->suggestedDays($profile, TravelMode::Bike));
    }

    public function test_a_stage_ends_at_a_lodging_when_it_is_close_to_the_ideal_point(): void
    {
        $profile = TrackProfile::fromPoints($this->points(450)); // ~50 km
        $lodging = fn (int $id, float $km) => [
            'id' => $id, 'name' => "Albergue {$id}", 'category' => 'Albergue',
            'lat' => 41.0, 'lon' => -8.6, 'distance_m' => $km * 1000, 'offset_m' => 50.0,
        ];

        $near = (new StagePlanner)->cuts($profile, TravelMode::Foot, 2, [$lodging(1, 22.5), $lodging(2, 26)]);
        $this->assertSame('Albergue 2', $near[0]['name']);
        $this->assertSame(26000.0, $near[0]['distance_m']);

        $far = (new StagePlanner)->cuts($profile, TravelMode::Foot, 2, [$lodging(1, 15)]);
        $this->assertSame('km 25,0', $far[0]['name']);
    }
}
