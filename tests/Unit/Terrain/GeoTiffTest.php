<?php

namespace Tests\Unit\Terrain;

use App\Terrain\GeoTiff;
use PHPUnit\Framework\TestCase;
use Tests\Support\GeoTiffBuilder;

class GeoTiffTest extends TestCase
{
    public function test_it_reads_the_header_of_a_tiled_float_geotiff(): void
    {
        $tiff = GeoTiffBuilder::build(10, 6, 4, -9.0, 42.0, 0.25, fn (int $x, int $y) => $x + 100.0 * $y);

        $header = GeoTiff::parseHeader($tiff);

        $this->assertSame(10, $header['width']);
        $this->assertSame(6, $header['height']);
        $this->assertSame(4, $header['tile_width']);
        $this->assertSame(8, $header['compression']);
        $this->assertSame(3, $header['predictor']);
        $this->assertTrue($header['pixel_is_point']);
        $this->assertSame(-9.0, $header['origin_x']);
        $this->assertSame(42.0, $header['origin_y']);
        $this->assertSame(0.25, $header['scale_x']);
        $this->assertCount(6, $header['tile_offsets']); // 3 × 2 mosaicos
    }

    public function test_it_decodes_tiles_with_the_floating_point_predictor(): void
    {
        foreach ([3, 1] as $predictor) {
            $tiff = GeoTiffBuilder::build(10, 6, 4, -9.0, 42.0, 0.25, fn (int $x, int $y) => $x + 100.0 * $y + 0.5, $predictor);
            $header = GeoTiff::parseHeader($tiff);

            // Mosaico 4 = segunda fila, segunda coluna: píxeis x 4..7, y 4..5.
            $data = substr($tiff, $header['tile_offsets'][4], $header['tile_byte_counts'][4]);
            $values = array_values(unpack('g*', GeoTiff::decodeTile($data, $header)) ?: []);

            $this->assertCount(16, $values);
            $this->assertSame(404.5, $values[0]);
            $this->assertSame(407.5, $values[3]);
            $this->assertSame(504.5, $values[4]);
        }
    }

    public function test_a_truncated_header_asks_for_more_bytes(): void
    {
        $tiff = GeoTiffBuilder::build(10, 6, 4, -9.0, 42.0, 0.25, fn () => 1.0);

        $this->expectExceptionMessage('faltam bytes');
        GeoTiff::parseHeader(substr($tiff, 0, 64));
    }
}
