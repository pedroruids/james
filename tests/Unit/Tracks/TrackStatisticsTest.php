<?php

namespace Tests\Unit\Tracks;

use App\Tracks\TrackPoint;
use App\Tracks\TrackStatistics;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class TrackStatisticsTest extends TestCase
{
    public function test_distance_uses_great_circle(): void
    {
        // 0,01° de latitude ≈ 1112 m.
        $stats = TrackStatistics::fromPoints([
            new TrackPoint(41.00, -8.0),
            new TrackPoint(41.01, -8.0),
        ]);

        $this->assertEqualsWithDelta(1112, $stats->distanceM, 1);
        $this->assertNull($stats->elevationGainM);
        $this->assertNull($stats->durationS);
    }

    public function test_elevation_ignores_small_noise(): void
    {
        $elevations = [100, 101, 100, 102, 101, 110, 109, 111, 100, 95];
        $points = array_map(
            fn ($i) => new TrackPoint(41 + $i * 0.0001, -8.0, (float) $elevations[$i]),
            array_keys($elevations),
        );

        $stats = TrackStatistics::fromPoints($points);

        $this->assertSame(10.0, $stats->elevationGainM);
        $this->assertSame(15.0, $stats->elevationLossM);
        $this->assertSame(95.0, $stats->minElevationM);
        $this->assertSame(111.0, $stats->maxElevationM);
    }

    public function test_duration_from_first_to_last_timestamp(): void
    {
        $stats = TrackStatistics::fromPoints([
            new TrackPoint(41.0, -8.0, time: new DateTimeImmutable('2026-05-01T07:00:00Z')),
            new TrackPoint(41.1, -8.0),
            new TrackPoint(41.2, -8.0, time: new DateTimeImmutable('2026-05-01T09:30:00Z')),
        ]);

        $this->assertSame(9000, $stats->durationS);
        $this->assertSame('2026-05-01T07:00:00+00:00', $stats->startedAt->format(DATE_ATOM));
    }
}
