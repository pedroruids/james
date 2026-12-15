<?php

namespace Tests\Unit\Tracks;

use App\Tracks\Parsers\FitParser;
use App\Tracks\TrackParseException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FitFileBuilder;

class FitParserTest extends TestCase
{
    public function test_it_reads_record_messages(): void
    {
        $fit = (new FitFileBuilder)
            ->courseName('Porto-Vilarinho')
            ->recordDefinition()
            ->record(41.1429, -8.6113, 78.4, 1777618800, 96)
            ->record(41.1530, -8.6180, 95.0, 1777620000)
            ->record(41.1650, -8.6260, null, 1777621500)
            ->build();

        $track = (new FitParser)->parse($fit);

        $this->assertSame('fit', $track->format);
        $this->assertSame('Porto-Vilarinho', $track->name);
        $this->assertCount(3, $track->points);
        $this->assertEqualsWithDelta(41.1429, $track->points[0]->lat, 1e-6);
        $this->assertEqualsWithDelta(-8.6113, $track->points[0]->lon, 1e-6);
        $this->assertEqualsWithDelta(78.4, $track->points[0]->elevation, 0.01);
        $this->assertSame(96, $track->points[0]->heartRate);
        $this->assertSame(1777618800, $track->points[0]->time->getTimestamp());
        $this->assertNull($track->points[1]->heartRate);
        $this->assertNull($track->points[2]->elevation);
    }

    public function test_it_reads_big_endian_and_compressed_timestamps(): void
    {
        $fit = (new FitFileBuilder)
            ->recordDefinition(0, bigEndian: true)
            ->record(41.0, -8.0, 10, 1777618800, local: 0, bigEndian: true)
            ->compressedRecordDefinition(1)
            ->compressedRecord(41.001, -8.001, 11, 5)
            ->compressedRecord(41.002, -8.002, 12, 30)
            ->build();

        $points = (new FitParser)->parse($fit)->points;

        $this->assertCount(3, $points);
        $this->assertEqualsWithDelta(-8.0, $points[0]->lon, 1e-6);
        $this->assertSame(1777618805, $points[1]->time->getTimestamp());
        $this->assertSame(1777618835, $points[2]->time->getTimestamp());
        $this->assertEqualsWithDelta(12.0, $points[2]->elevation, 0.01);
    }

    public function test_it_rejects_non_fit_files(): void
    {
        $this->expectException(TrackParseException::class);

        (new FitParser)->parse('isto não é um FIT');
    }

    public function test_it_rejects_truncated_files(): void
    {
        $fit = (new FitFileBuilder)
            ->recordDefinition()
            ->record(41.0, -8.0, 10, 1777618800)
            ->record(41.1, -8.1, 10, 1777618860)
            ->build();

        $this->expectException(TrackParseException::class);

        (new FitParser)->parse(substr($fit, 0, -12));
    }
}
