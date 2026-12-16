<?php

namespace Tests\Feature\Itineraries;

use App\Itineraries\CaminhoImporter;
use App\Models\Itinerary;
use App\Models\User;
use App\Osm\OsmRoute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class CaminhoImportTest extends TestCase
{
    use RefreshDatabase;

    private const RELATION = 12786090;

    /**
     * Relação OSM com uma via por troço entre as localidades do piloto
     * (mais uma antes do Porto), com vias pares escritas ao contrário.
     */
    private function osmXml(): string
    {
        $config = require base_path('database/data/caminhos/portugues-central.php');
        $places = [['lon' => -8.45, 'lat' => 40.30], $config['start'], ...$config['stages']];

        $nodes = '';
        $ways = '';
        $members = '';
        $id = 1;
        $nodeIds = [];

        foreach ($places as $i => $place) {
            $nodeIds[$i] = $id;
            $nodes .= sprintf('<node id="%d" lat="%.7F" lon="%.7F"/>', $id++, $place['lat'], $place['lon']);
        }

        for ($i = 1; $i < count($places); $i++) {
            // Um ponto a meio para as vias terem mais do que dois nós.
            $mid = $id++;
            $nodes .= sprintf(
                '<node id="%d" lat="%.7F" lon="%.7F"/>',
                $mid,
                ($places[$i - 1]['lat'] + $places[$i]['lat']) / 2,
                ($places[$i - 1]['lon'] + $places[$i]['lon']) / 2,
            );
            $refs = [$nodeIds[$i - 1], $mid, $nodeIds[$i]];
            if ($i % 2 === 0) {
                $refs = array_reverse($refs);
            }
            $ways .= sprintf('<way id="%d">%s</way>', 100 + $i, implode('', array_map(fn ($r) => "<nd ref=\"{$r}\"/>", $refs)));
            $members .= sprintf('<member type="way" ref="%d" role=""/>', 100 + $i);
        }

        // Uma variante que não entra no traçado principal.
        $members .= '<member type="way" ref="999" role="alternative"/>';
        $ways .= '<way id="999"><nd ref="1"/><nd ref="2"/></way>';

        return '<?xml version="1.0"?><osm version="0.6">'.$nodes.$ways
            .'<relation id="'.self::RELATION.'"><tag k="name" v="Caminho Português de Santiago"/><tag k="route" v="hiking"/>'
            .$members.'</relation></osm>';
    }

    public function test_osm_ways_are_chained_into_one_line(): void
    {
        $route = OsmRoute::fromXml($this->osmXml(), self::RELATION);
        ['coordinates' => $line, 'gaps' => $gaps] = $route->chain();

        $this->assertSame('Caminho Português de Santiago', $route->tags['name']);
        $this->assertCount(12, $route->ways); // sem a variante
        $this->assertSame(0, $gaps);
        // 13 localidades + 12 pontos a meio, sem repetir as junções.
        $this->assertCount(25, $line);
        $this->assertSame([-8.45, 40.3], $line[0]);
        $this->assertSame([-8.5446, 42.8806], $line[24]);
    }

    public function test_places_far_from_the_route_are_rejected(): void
    {
        $line = [[-8.6, 41.0], [-8.6, 41.1]];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Lisboa fica a');
        CaminhoImporter::cuts($line, [['name' => 'Porto', 'lon' => -8.6, 'lat' => 41.0], ['to' => 'Lisboa', 'lon' => -9.14, 'lat' => 38.72]]);
    }

    public function test_the_command_creates_the_pilot_route_with_its_stages(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['email' => 'pedro@example.com']);
        $path = tempnam(sys_get_temp_dir(), 'osm');
        file_put_contents((string) $path, $this->osmXml());

        $this->artisan('james:caminho', ['--owner' => 'pedro@example.com', '--file' => $path])
            ->expectsOutputToContain('Rota criada: /rotas/caminho-portugues-central')
            ->assertSuccessful();

        $itinerary = Itinerary::query()->where('slug', 'caminho-portugues-central')->sole();
        $legs = $itinerary->legs()->with('track')->orderBy('position')->get();

        $this->assertSame($owner->id, $itinerary->user_id);
        $this->assertSame('pilgrimage', $itinerary->activity_type->value);
        $this->assertCount(11, $legs);
        $this->assertSame('Porto (Sé) → Vilarinho', $legs[0]->name);
        $this->assertSame('Padrón → Santiago de Compostela', $legs[10]->name);
        $this->assertSame('stage', $legs[0]->kind);
        // Troço reto de ~19 km densificado a cada 25 m ou menos.
        $this->assertGreaterThan(700, $legs[0]->track->points_count);
        $this->assertEqualsWithDelta(19.6, $legs[0]->track->distance_m / 1000, 0.5);

        // Sem --replace não duplica; com --replace refaz.
        $this->artisan('james:caminho', ['--owner' => 'pedro@example.com', '--file' => $path])->assertFailed();
        $this->artisan('james:caminho', ['--owner' => 'pedro@example.com', '--file' => $path, '--replace' => true])->assertSuccessful();
        $this->assertSame(1, Itinerary::query()->count());
        $this->assertSame(11, $owner->tracks()->count());
    }

    public function test_the_command_downloads_the_relation_from_openstreetmap(): void
    {
        Storage::fake('local');
        User::factory()->create(['email' => 'pedro@example.com']);
        Http::fake(['api.openstreetmap.org/*' => Http::response($this->osmXml())]);

        $this->artisan('james:caminho', ['--owner' => 'pedro@example.com'])->assertSuccessful();

        Http::assertSent(fn ($r) => $r->url() === 'https://api.openstreetmap.org/api/0.6/relation/12786090/full');
        $this->artisan('james:caminho', ['--owner' => 'ninguem@example.com'])->assertFailed();
        $this->artisan('james:caminho', ['caminho' => '../segredo', '--owner' => 'pedro@example.com'])->assertFailed();
    }
}
