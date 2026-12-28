<?php

namespace Tests\Feature\Itineraries;

use App\Enums\TravelMode;
use App\Itineraries\CaminhoImporter;
use App\Itineraries\PlanCopier;
use App\Itineraries\PlanSpan;
use App\Itineraries\StageAdjuster;
use App\Models\Caminho;
use App\Models\Track;
use App\Models\User;
use App\Osm\OsmRoute;
use App\Osm\OsmRouteGraph;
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
        $places = [['lon' => -8.45, 'lat' => 40.30], $config['start'], ...$config['plans']['foot']['stages']];
        // O traçado também passa nas pontas do desvio da Labruja (depois de Ponte de Lima).
        $detour = $config['plans']['bike']['detours'][0];
        array_splice($places, 5, 0, [$detour['from'], $detour['to']]);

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

    public function test_the_line_follows_the_ways_between_places(): void
    {
        $route = OsmRoute::fromXml($this->osmXml(), self::RELATION);
        $line = (new OsmRouteGraph([$route]))->line([[-8.45, 40.3], [-8.5446, 42.8806]]);

        $this->assertSame('Caminho Português de Santiago', $route->tags['name']);
        $this->assertCount(14, $route->ways); // sem a variante
        // 15 localidades + 14 pontos a meio, sem repetir as junções.
        $this->assertNotNull($line);
        $this->assertCount(29, $line);
        $this->assertSame([-8.45, 40.3], $line[0]);
        $this->assertSame([-8.5446, 42.8806], $line[28]);
    }

    /**
     * @param  list<list<array{0: float, 1: float}>>  $ways
     */
    private function route(array $ways): OsmRoute
    {
        return new OsmRoute(1, [], $ways);
    }

    public function test_relations_are_joined_and_branches_left_out(): void
    {
        $graph = new OsmRouteGraph([
            // Com um ramo que não leva a lado nenhum.
            $this->route([[[-8.0, 42.0], [-8.01, 42.0]], [[-8.01, 42.0], [-8.01, 42.02]]]),
            // Começa a uns 80 m do fim da primeira.
            $this->route([[[-8.02, 42.0], [-8.011, 42.0]]]),
        ]);

        $this->assertSame(
            [[-8.0, 42.0], [-8.01, 42.0], [-8.011, 42.0], [-8.02, 42.0]],
            $graph->line([[-8.0, 42.0], [-8.02, 42.0]]),
        );
    }

    public function test_a_small_gap_does_not_send_a_loop_the_other_way_round(): void
    {
        // Um quadrado que não fecha: faltam uns 50 m entre as duas pontas.
        $graph = new OsmRouteGraph([$this->route([
            [[-8.0, 42.0], [-8.0, 42.1], [-8.1, 42.1], [-8.1, 42.0], [-8.0006, 42.0]],
        ])]);

        $this->assertSame([[-8.1, 42.0], [-8.0006, 42.0], [-8.0, 42.0]], $graph->line([[-8.1, 42.0], [-8.0, 42.0]]));
    }

    public function test_pieces_far_apart_have_no_line(): void
    {
        $graph = new OsmRouteGraph([$this->route([
            [[-8.0, 42.0], [-8.01, 42.0]],
            [[-8.02, 42.0], [-8.03, 42.0]], // a mais de 800 m
        ])]);

        $this->assertNull($graph->line([[-8.0, 42.0], [-8.03, 42.0]]));
    }

    public function test_extra_roles_bring_the_marked_branches(): void
    {
        $this->assertCount(15, OsmRoute::fromXml($this->osmXml(), self::RELATION, ['alternative'])->ways);
    }

    public function test_every_caminho_file_is_complete(): void
    {
        $files = array_filter(
            (array) glob(base_path('database/data/caminhos/*.php')),
            fn ($file) => preg_match('/^[a-z]/', basename((string) $file)) && basename((string) $file) !== 'em-preparacao.php',
        );
        $this->assertCount(20, $files);

        foreach ($files as $file) {
            $slug = basename((string) $file, '.php');
            $this->artisan('james:caminho', ['caminho' => $slug, '--conteudo' => true])->assertSuccessful();

            $config = require $file;
            $this->assertSame($config['kind'] ?? 'santiago', str_starts_with($slug, 'gr') ? 'gr' : 'santiago', $slug);
            $this->assertSame(array_keys($config['guide']), array_keys($config['plans']), $slug);
            // Só a GR50 se faz apenas a pé.
            $this->assertSame($slug === 'gr50-peneda-geres' ? ['foot'] : ['foot', 'bike'], array_keys($config['plans']), $slug);
            if (isset($config['plans']['bike'])) {
                $this->assertGreaterThan(count($config['plans']['bike']['stages']), count($config['plans']['foot']['stages']), $slug);
            }

            // Todos os desvios têm um aviso por confirmar no sítio onde começam.
            $alerts = array_filter($config['points'], fn (array $p) => ($p['confirmed'] ?? true) === false);
            foreach ($config['plans']['bike']['detours'] ?? [] as $detour) {
                $near = array_filter($alerts, fn (array $p) => OsmRoute::distance(
                    [$p['lon'], $p['lat']],
                    [$detour['from']['lon'], $detour['from']['lat']],
                ) < 100);
                $this->assertNotEmpty($near, "{$slug}: {$detour['from']['name']}");
            }
        }

        $this->assertSame(20, Caminho::query()->distinct()->count('position'));
    }

    public function test_places_far_from_the_route_are_rejected(): void
    {
        $line = [[-8.6, 41.0], [-8.6, 41.1]];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Lisboa fica a');
        CaminhoImporter::cuts($line, [['name' => 'Porto', 'lon' => -8.6, 'lat' => 41.0], ['to' => 'Lisboa', 'lon' => -9.14, 'lat' => 38.72]]);
    }

    public function test_a_detour_replaces_that_part_of_the_line(): void
    {
        $line = [[-8.6, 41.0], [-8.6, 41.1], [-8.6, 41.2], [-8.6, 41.3], [-8.6, 41.4]];

        $this->assertSame(
            [[-8.6, 41.0], [-8.6, 41.1], [-8.7, 41.2], [-8.6, 41.3], [-8.6, 41.4]],
            CaminhoImporter::withDetours($line, [[
                'from' => ['name' => 'A', 'lon' => -8.6, 'lat' => 41.1],
                'to' => ['name' => 'B', 'lon' => -8.6, 'lat' => 41.3],
                'line' => [[-8.7, 41.2]],
            ]]),
        );
    }

    private function publish(): void
    {
        $folder = sys_get_temp_dir().'/osm-'.getmypid();
        @mkdir($folder);
        file_put_contents($folder.'/'.self::RELATION.'.xml', $this->osmXml());
        $this->artisan('james:caminho', ['--pasta' => $folder])->assertSuccessful();
    }

    public function test_the_command_publishes_a_plan_per_mode(): void
    {
        Storage::fake('local');
        $this->publish();

        $caminho = Caminho::query()->where('slug', 'portugues-central')->sole();
        $foot = $caminho->plan(TravelMode::Foot);
        $bike = $caminho->plan(TravelMode::Bike);

        $this->assertNotNull($foot);
        $this->assertNotNull($bike);
        $this->assertSame(CaminhoImporter::OWNER_EMAIL, $foot->user->email);
        $this->assertSame('caminho-portugues-central-a-pe', $foot->slug);

        $legs = $foot->legs()->with('track')->get();
        $this->assertCount(11, $legs);
        $this->assertSame('Porto (Sé) → Vilarinho', $legs[0]->name);
        $this->assertSame('Padrón → Santiago de Compostela', $legs[10]->name);
        // Troço reto de ~19 km densificado a cada 25 m ou menos.
        $this->assertGreaterThan(700, $legs[0]->track->points_count);
        $this->assertEqualsWithDelta(19.6, $legs[0]->track->distance_m / 1000, 0.5);

        $this->assertSame(
            ['Porto (Sé) → Barcelos', 'Barcelos → Tui', 'Tui → Pontevedra', 'Pontevedra → Santiago de Compostela'],
            $bike->legs()->pluck('name')->all(),
        );
        $this->assertStringContainsString(
            'openstreetmap.org/copyright',
            (string) Storage::disk('local')->get($legs[0]->track->source_path),
        );
    }

    public function test_publishing_again_keeps_the_plans_and_the_tracks_people_use(): void
    {
        Storage::fake('local');
        $this->publish();

        $caminho = Caminho::query()->sole();
        $foot = $caminho->plan(TravelMode::Foot);
        $this->assertNotNull($foot);
        $line = app(StageAdjuster::class)->line($foot);
        $copy = app(PlanCopier::class)->copy(User::factory()->create(), $foot, 'A minha', new PlanSpan($line->pieces[9]['start']));
        $kept = $copy->legs()->pluck('track_id');

        $this->publish();

        $this->assertSame($foot->id, $caminho->plan(TravelMode::Foot)?->id);
        $this->assertSame(1, Caminho::query()->count());
        // 15 etapas novas e as 2 antigas que a cópia usa; nenhum ficheiro fica para trás.
        $this->assertSame(17, Track::query()->count());
        $this->assertSame(2, Track::query()->whereIn('id', $kept)->count());
        $this->assertCount(17, Storage::disk('local')->allFiles());
    }

    public function test_the_content_can_be_updated_without_touching_the_stages(): void
    {
        Storage::fake('local');
        $this->publish();
        $caminho = Caminho::query()->sole();
        $caminho->update(['summary' => 'Antigo']);
        $tracks = Track::query()->pluck('id')->all();
        $points = $caminho->points()->count();

        $this->artisan('james:caminho', ['--conteudo' => true])->assertSuccessful();

        $this->assertStringContainsString('serra da Labruja', (string) $caminho->refresh()->summary);
        $this->assertSame($points, $caminho->points()->count());
        $this->assertSame($tracks, Track::query()->pluck('id')->all());
    }

    public function test_the_command_downloads_the_relation_from_openstreetmap(): void
    {
        Storage::fake('local');
        Http::fake(['api.openstreetmap.org/*' => Http::response($this->osmXml())]);

        $this->artisan('james:caminho')->assertSuccessful();

        Http::assertSent(fn ($r) => $r->url() === 'https://api.openstreetmap.org/api/0.6/relation/12786090/full');
        $this->artisan('james:caminho', ['caminho' => '../segredo'])->assertFailed();
        $this->artisan('james:caminho', ['caminho' => '_comum'])->assertFailed();
    }
}
