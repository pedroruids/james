<?php

namespace Tests\Unit\Tracks;

use App\Tracks\Parsers\TcxParser;
use App\Tracks\TrackParseException;
use PHPUnit\Framework\TestCase;

class TcxParserTest extends TestCase
{
    public function test_it_reads_points_and_ignores_those_without_position(): void
    {
        // Os espaços antes da declaração XML vêm assim no arquivo do Strava.
        $track = (new TcxParser)->parse('          '.self::tcx(<<<'XML'
            <Trackpoint><Time>2016-05-01T07:00:00Z</Time>
              <Position><LatitudeDegrees>41.1429</LatitudeDegrees><LongitudeDegrees>-8.6113</LongitudeDegrees></Position>
              <AltitudeMeters>78.0</AltitudeMeters><HeartRateBpm><Value>96</Value></HeartRateBpm></Trackpoint>
            <Trackpoint><Time>2016-05-01T07:00:05Z</Time></Trackpoint>
            <Trackpoint><Time>2016-05-01T07:00:10Z</Time>
              <Position><LatitudeDegrees>41.1530</LatitudeDegrees><LongitudeDegrees>-8.6180</LongitudeDegrees></Position></Trackpoint>
            XML));

        $this->assertSame('tcx', $track->format);
        $this->assertCount(2, $track->points);
        $this->assertSame(41.1429, $track->points[0]->lat);
        $this->assertSame(-8.6113, $track->points[0]->lon);
        $this->assertSame(78.0, $track->points[0]->elevation);
        $this->assertSame(96, $track->points[0]->heartRate);
        $this->assertSame('2016-05-01T07:00:00+00:00', $track->points[0]->time->format(DATE_ATOM));
        $this->assertNull($track->points[1]->elevation);
    }

    public function test_it_rejects_indoor_workouts(): void
    {
        $this->expectException(TrackParseException::class);

        (new TcxParser)->parse(self::tcx('<Trackpoint><Time>2016-05-01T07:00:00Z</Time></Trackpoint>'));
    }

    public static function tcx(string $points): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<TrainingCenterDatabase xmlns="http://www.garmin.com/xmlschemas/TrainingCenterDatabase/v2">'
            .'<Activities><Activity Sport="Biking"><Lap><Track>'.$points.'</Track></Lap></Activity></Activities>'
            .'</TrainingCenterDatabase>';
    }
}
