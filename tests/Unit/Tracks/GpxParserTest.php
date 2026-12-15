<?php

namespace Tests\Unit\Tracks;

use App\Tracks\Parsers\GpxParser;
use App\Tracks\TrackParseException;
use PHPUnit\Framework\TestCase;

class GpxParserTest extends TestCase
{
    public function test_it_reads_track_points_name_and_extensions(): void
    {
        $track = (new GpxParser)->parse(file_get_contents(__DIR__.'/../../Fixtures/porto-vilarinho.gpx'));

        $this->assertSame('gpx', $track->format);
        $this->assertSame('Caminho Português: Porto → Vilarinho', $track->name);
        $this->assertSame('Primeira etapa do Caminho Português Central.', $track->description);
        $this->assertCount(7, $track->points);
        $this->assertSame(41.1429, $track->points[0]->lat);
        $this->assertSame(-8.6113, $track->points[0]->lon);
        $this->assertSame(78.0, $track->points[0]->elevation);
        $this->assertSame(96, $track->points[0]->heartRate);
        $this->assertSame('2026-05-01T07:00:00+00:00', $track->points[0]->time->format(DATE_ATOM));
    }

    public function test_it_falls_back_to_route_points(): void
    {
        $gpx = <<<'GPX'
            <gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
              <rte><name>Plano</name>
                <rtept lat="41.0" lon="-8.0"/><rtept lat="41.1" lon="-8.1"/>
              </rte>
            </gpx>
            GPX;

        $track = (new GpxParser)->parse($gpx);

        $this->assertSame('Plano', $track->name);
        $this->assertCount(2, $track->points);
        $this->assertNull($track->points[0]->elevation);
    }

    public function test_it_reads_gpx_without_namespace(): void
    {
        $gpx = '<gpx><trk><trkseg><trkpt lat="1" lon="2"/><trkpt lat="1.1" lon="2.1"/></trkseg></trk></gpx>';

        $this->assertCount(2, (new GpxParser)->parse($gpx)->points);
    }

    public function test_it_rejects_invalid_files(): void
    {
        $this->expectException(TrackParseException::class);

        (new GpxParser)->parse('<html>not a track</html>');
    }

    public function test_it_rejects_tracks_with_less_than_two_points(): void
    {
        $this->expectException(TrackParseException::class);

        (new GpxParser)->parse('<gpx><trk><trkseg><trkpt lat="1" lon="2"/></trkseg></trk></gpx>');
    }
}
