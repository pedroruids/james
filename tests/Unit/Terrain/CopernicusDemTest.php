<?php

namespace Tests\Unit\Terrain;

use App\Terrain\CopernicusDem;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\GeoTiffBuilder;
use Tests\TestCase;

class CopernicusDemTest extends TestCase
{
    private const BASE = 'https://dem.test';

    /**
     * Um grau (N41 W009) com 11×11 píxeis de 0,1°: altitude = 10·coluna + linha.
     */
    private function fakeBucket(): string
    {
        $tiff = GeoTiffBuilder::build(11, 11, 4, -9.0, 42.0, 0.1, fn (int $x, int $y) => 10.0 * $x + $y);
        $name = 'Copernicus_DSM_COG_10_N41_00_W009_00_DEM';

        Http::fake(function (Request $request) use ($tiff, $name) {
            if (! str_contains($request->url(), $name)) {
                return Http::response('NoSuchKey', 404);
            }

            preg_match('/bytes=(\d+)-(\d+)/', $request->header('Range')[0] ?? '', $m);
            $from = (int) ($m[1] ?? 0);
            $to = (int) ($m[2] ?? strlen($tiff) - 1);

            return Http::response(substr($tiff, $from, $to - $from + 1), 206);
        });

        return $name;
    }

    public function test_file_names_follow_the_copernicus_grid(): void
    {
        $this->assertSame('Copernicus_DSM_COG_10_N41_00_W009_00_DEM', CopernicusDem::fileName(-8.62, 41.53));
        $this->assertSame('Copernicus_DSM_COG_10_S23_00_E046_00_DEM', CopernicusDem::fileName(46.6, -22.1));
    }

    public function test_it_interpolates_the_elevation_from_the_tiles(): void
    {
        $this->fakeBucket();
        $dem = new CopernicusDem(self::BASE, Storage::fake('dem'));

        // Píxel (2, 3) fica em lon -8.8, lat 41.7 → 10·2 + 3 = 23.
        $this->assertSame(23.0, $dem->elevation(-8.8, 41.7));
        // A meio entre (2,3)=23 e (3,3)=33.
        $this->assertSame(28.0, $dem->elevation(-8.75, 41.7));
        // Entre mosaicos: (3,3)=33 e (4,3)=43.
        $this->assertSame(38.0, $dem->elevation(-8.65, 41.7));
        // Sem ficheiro (mar): null.
        $this->assertNull($dem->elevation(-10.5, 41.5));
    }

    public function test_tiles_are_kept_on_disk_and_not_downloaded_again(): void
    {
        $this->fakeBucket();
        $disk = Storage::fake('dem');

        (new CopernicusDem(self::BASE, $disk))->elevations([[-8.8, 41.7], [-8.75, 41.7]]);
        $requests = count(Http::recorded());
        $this->assertGreaterThan(0, $requests);
        $this->assertTrue($disk->exists('dem/Copernicus_DSM_COG_10_N41_00_W009_00_DEM/header.json'));

        $again = (new CopernicusDem(self::BASE, $disk))->elevations([[-8.8, 41.7], [-8.75, 41.7]]);

        $this->assertSame([23.0, 28.0], $again);
        $this->assertCount($requests, Http::recorded());
    }

    public function test_network_errors_give_no_elevation(): void
    {
        Http::fake(fn () => Http::response('erro', 500));

        $dem = new CopernicusDem(self::BASE, Storage::fake('dem'));

        $this->assertSame([null], $dem->elevations([[-8.8, 41.7]]));
    }
}
