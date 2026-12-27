<?php

namespace Tests\Feature\Pois;

use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\Track;
use App\Osm\OsmFeature;
use App\Pois\OsmPoiImporter;
use App\Pois\OsmPoiMapper;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OsmPoiImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PoiCategorySeeder::class);
        Storage::fake('local');
    }

    /** Rota com uma etapa norte-sul em lon -8.6, de lat 41.00 a 41.02. */
    private function itinerary(): Itinerary
    {
        $itinerary = Itinerary::factory()->create(['name' => 'Caminho de teste']);
        $track = Track::factory()->along([[-8.6, 41.00, 10.0], [-8.6, 41.02, 20.0]])->create();
        $itinerary->addLeg($track);

        return $itinerary;
    }

    private function xml(): string
    {
        return <<<'XML'
            <?xml version="1.0"?>
            <osm version="0.6">
              <node id="1" lat="41.005" lon="-8.6005">
                <tag k="tourism" v="hostel"/><tag k="name" v="Albergue de Teste"/>
                <tag k="website" v="albergue.example.pt"/><tag k="phone" v="+351 252 000 000;+351 910 000 000"/>
              </node>
              <node id="2" lat="41.010" lon="-8.6010"><tag k="amenity" v="drinking_water"/></node>
              <node id="3" lat="41.012" lon="-8.6010"><tag k="amenity" v="drinking_water"/><tag k="drinking_water" v="no"/></node>
              <node id="4" lat="41.015" lon="-8.5500"><tag k="amenity" v="cafe"/><tag k="name" v="Café Longe"/></node>
              <node id="5" lat="41.016" lon="-8.6002"><tag k="amenity" v="restaurant"/></node>
              <node id="6" lat="41.017" lon="-8.6001"><tag k="highway" v="crossing"/></node>
              <node id="10" lat="41.0180" lon="-8.6004"/>
              <node id="11" lat="41.0182" lon="-8.6004"/>
              <node id="12" lat="41.0182" lon="-8.6006"/>
              <way id="20">
                <nd ref="10"/><nd ref="11"/><nd ref="12"/><nd ref="10"/>
                <tag k="amenity" v="place_of_worship"/><tag k="name" v="Igreja de Teste"/>
                <tag k="addr:street" v="Rua da Igreja"/><tag k="addr:city" v="Vila"/>
              </way>
              <way id="21"><center lat="41.019" lon="-8.6003"/><tag k="historic" v="castle"/><tag k="name" v="Castelo"/></way>
            </osm>
            XML;
    }

    public function test_osm_tags_are_mapped_to_categories(): void
    {
        $features = OsmFeature::fromXml($this->xml());
        $byRef = collect($features)->keyBy(fn (OsmFeature $f) => $f->ref());

        $this->assertCount(8, $features); // nós e vias com etiquetas
        $this->assertSame('albergue', OsmPoiMapper::category($byRef['osm:node/1']));
        $this->assertSame('agua', OsmPoiMapper::category($byRef['osm:node/2']));
        $this->assertNull(OsmPoiMapper::category($byRef['osm:node/3'])); // não potável
        $this->assertNull(OsmPoiMapper::category($byRef['osm:node/6']));
        $this->assertSame('igreja', OsmPoiMapper::category($byRef['osm:way/20']));
        $this->assertEqualsWithDelta(41.0181, $byRef['osm:way/20']->lat, 0.0001); // centro calculado
        $this->assertSame(41.019, $byRef['osm:way/21']->lat); // centro do Overpass

        $albergue = OsmPoiMapper::map($byRef['osm:node/1']);
        $this->assertSame('https://albergue.example.pt', $albergue['website'] ?? null);
        $this->assertSame('+351 252 000 000', $albergue['phone'] ?? null);
        $this->assertSame('Fonte', OsmPoiMapper::map($byRef['osm:node/2'])['name'] ?? null);
        $this->assertNull(OsmPoiMapper::map($byRef['osm:node/5'])); // restaurante sem nome
        $this->assertSame('Rua da Igreja, Vila', OsmPoiMapper::map($byRef['osm:way/20'])['address'] ?? null);
    }

    public function test_only_pois_near_the_route_are_imported_once(): void
    {
        $itinerary = $this->itinerary();
        $importer = app(OsmPoiImporter::class);
        $features = OsmFeature::fromXml($this->xml());

        $stats = $importer->import($features, $itinerary, 300);

        // Albergue, fonte, igreja e castelo; o café fica a 4 km.
        $this->assertSame(['created' => 4, 'updated' => 0, 'far' => 1, 'ignored' => 3], $stats);
        $poi = Poi::query()->where('source_ref', 'osm:node/1')->sole();
        $this->assertSame(Poi::SOURCE_OSM, $poi->source);
        $this->assertSame(Poi::STATUS_APPROVED, $poi->status);
        $this->assertNull($poi->user_id);

        // Reimportar atualiza, não duplica; e não mexe em fichas que deixaram de ser do OSM.
        Poi::query()->where('source_ref', 'osm:way/21')->update(['source' => Poi::SOURCE_ADMIN, 'name' => 'Castelo (editado)']);
        $again = $importer->import($features, $itinerary, 300);

        $this->assertSame(3, $again['updated']);
        $this->assertSame(4, Poi::query()->count());
        $this->assertSame('Castelo (editado)', Poi::query()->where('source_ref', 'osm:way/21')->value('name'));
    }

    public function test_the_command_reads_tiles_from_the_osm_api_and_splits_big_ones(): void
    {
        $itinerary = $this->itinerary();
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            $calls++;

            // O primeiro mosaico tem "demasiados nós": tem de ser dividido.
            return $calls === 1
                ? Http::response('You requested too many nodes', 400)
                : Http::response($this->xml());
        });

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug, '--fonte' => 'api'])
            ->expectsOutputToContain('4 POIs novos')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.openstreetmap.org/api/0.6/map?bbox='));
        $this->assertGreaterThan(4, $calls);
        $this->assertSame(4, Poi::query()->count());
    }

    public function test_the_osm_api_is_retried_when_it_is_busy(): void
    {
        $itinerary = $this->itinerary();
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            $calls++;

            // Primeiro pedido: limite de pedidos (429). O seguinte já responde.
            return $calls === 1
                ? Http::response('Too many requests', 429, ['Retry-After' => '2'])
                : Http::response($this->xml());
        });

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug, '--fonte' => 'api'])
            ->expectsOutputToContain('nova tentativa daqui a 2 s')
            ->expectsOutputToContain('4 POIs novos')
            ->assertSuccessful();
    }

    public function test_the_command_gives_up_after_repeated_busy_answers(): void
    {
        $itinerary = $this->itinerary();
        Http::fake(['*' => Http::response('Too many requests', 429)]);

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug, '--fonte' => 'api'])->assertFailed();
        Http::assertSentCount(6);
    }

    public function test_the_command_can_use_overpass(): void
    {
        $itinerary = $this->itinerary();
        Http::fake(['overpass.private.coffee/*' => Http::response($this->xml())]);

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug])->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains((string) $r['data'], 'out center tags'));
        $this->artisan('james:pois-osm', ['rota' => 'nao-existe'])->assertFailed();
        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug, '--fonte' => 'outra'])->assertFailed();
    }

    public function test_overpass_resumes_where_it_failed(): void
    {
        $itinerary = $this->itinerary();
        $itinerary->addLeg(Track::factory()->along([[-8.6, 41.02, 20.0], [-8.6, 41.04, 30.0]])->create());

        $calls = 0;
        $down = true;
        Http::fake(function (Request $request) use (&$calls, &$down) {
            $calls++;

            // A primeira etapa responde; a segunda só depois de o serviço voltar.
            return $calls > 1 && $down ? Http::failedConnection() : Http::response($this->xml());
        });

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug])->assertFailed();
        $this->assertSame(7, $calls); // 1 + 6 tentativas
        $this->assertSame(0, Poi::query()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $down = false;
        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug])->assertSuccessful();
        $this->assertSame(8, $calls); // só a etapa que faltava
        $this->assertSame(4, Poi::query()->count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_the_next_overpass_server_is_tried_when_the_first_refuses(): void
    {
        $itinerary = $this->itinerary();
        Http::fake([
            'overpass.private.coffee/*' => Http::response('Forbidden', 403),
            'overpass-api.de/*' => Http::response($this->xml()),
        ]);

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug])->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame(4, Poi::query()->count());
    }

    public function test_an_incomplete_overpass_answer_is_not_imported(): void
    {
        $itinerary = $this->itinerary();
        Http::fake(['*' => Http::response(str_replace('</osm>', '<remark> runtime error: Query timed out </remark></osm>', $this->xml()))]);

        $this->artisan('james:pois-osm', ['rota' => $itinerary->slug])
            ->expectsOutputToContain('Query timed out')
            ->assertFailed();
        $this->assertSame(0, Poi::query()->count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
}
