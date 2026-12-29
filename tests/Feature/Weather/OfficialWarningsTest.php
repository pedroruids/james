<?php

namespace Tests\Feature\Weather;

use App\Models\Track;
use App\Weather\OfficialWarnings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PharData;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeWeather;
use Tests\TestCase;

class OfficialWarningsTest extends TestCase
{
    use RefreshDatabase;

    private const FEED = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/rss/CAP_AFAE_ATOM.xml';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-10 12:00:00');
        Http::preventStrayRequests();
        FakeWeather::forecast();
    }

    public function test_portuguese_warnings_reach_the_tracks_of_their_district(): void
    {
        $this->sources(ipma: [
            $this->ipma('PTO', 'orange', 'Trovoada', 'Condições favoráveis a granizo.'),
            $this->ipma('PTO', 'yellow', 'Agitação Marítima'),
            $this->ipma('PTO', 'green', 'Vento'),
            $this->ipma('FAR', 'red', 'Tempo Quente'),
        ], fire: ['1312' => 5, '0805' => 5]);

        $this->assertSame(['ipma' => 2, 'ipma-fire' => 2, 'aemet' => 0], app(OfficialWarnings::class)->refresh());

        // Porto: a trovoada do distrito e o risco de incêndio do município, o pior primeiro.
        $alerts = $this->alerts(-8.61, 41.16, '2026-07-11')->json('alerts');
        $this->assertSame([['fire', 'red', 'ipma'], ['thunder', 'orange', 'ipma']], array_map(
            fn (array $a) => [$a['kind'], $a['level'], $a['source']], $alerts,
        ));
        $this->assertSame('Condições favoráveis a granizo.', $alerts[1]['text']);

        // Noutro dia, ou noutro país, não há nada.
        $this->alerts(-8.61, 41.16, '2026-07-14')->assertJsonPath('alerts', []);
        $this->alerts(-8.54, 42.88, '2026-07-11')->assertJsonPath('alerts', []);
    }

    public function test_spanish_warnings_use_their_own_area(): void
    {
        $this->sources(aemet: [
            $this->cap('TO;Tormentas', 'naranja', '42.7,-8.8 42.7,-8.3 43.1,-8.3 43.1,-8.8 42.7,-8.8'),
            $this->cap('CO;Costeros', 'rojo', '42.7,-8.8 42.7,-8.3 43.1,-8.3 43.1,-8.8 42.7,-8.8'),
            $this->cap('VI;Vientos', 'verde', '42.7,-8.8 42.7,-8.3 43.1,-8.3 43.1,-8.8 42.7,-8.8'),
        ]);

        $this->assertSame(1, app(OfficialWarnings::class)->refresh()['aemet']);
        $this->alerts(-8.54, 42.88, '2026-07-11')
            ->assertJsonCount(1, 'alerts')
            ->assertJsonPath('alerts.0.kind', 'thunder')
            ->assertJsonPath('alerts.0.level', 'orange')
            ->assertJsonPath('alerts.0.source', 'aemet')
            ->assertJsonPath('alerts.0.area', 'Interior de Pontevedra');
        $this->alerts(-8.61, 41.16, '2026-07-11')->assertJsonPath('alerts', []);
    }

    public function test_a_source_that_fails_keeps_what_it_had(): void
    {
        $this->sources(ipma: [$this->ipma('PTO', 'orange', 'Trovoada')]);
        app(OfficialWarnings::class)->refresh();
        $before = DB::table('weather_warnings')->count();
        $this->assertGreaterThan(0, $before);

        Http::swap(new Factory);
        Http::fake(['*' => Http::response('Erro', 503)]);

        $this->assertSame(['ipma' => null, 'ipma-fire' => null, 'aemet' => null], app(OfficialWarnings::class)->refresh());
        $this->assertSame($before, DB::table('weather_warnings')->count());
    }

    /**
     * @return array<string, string>
     */
    private function ipma(string $area, string $level, string $kind, string $text = ''): array
    {
        return [
            'text' => $text, 'awarenessTypeName' => $kind, 'idAreaAviso' => $area, 'awarenessLevelID' => $level,
            'startTime' => '2026-07-11T12:00:00', 'endTime' => '2026-07-11T18:00:00',
        ];
    }

    private function cap(string $kind, string $level, string $polygon): string
    {
        $info = fn (string $language) => <<<XML
            <info><language>{$language}</language>
                <eventCode><valueName>AEMET-Meteoalerta fenomeno</valueName><value>{$kind}</value></eventCode>
                <onset>2026-07-11T14:00:00+02:00</onset><expires>2026-07-11T20:59:59+02:00</expires>
                <description>Tormentas fuertes.</description>
                <parameter><valueName>AEMET-Meteoalerta nivel</valueName><value>{$level}</value></parameter>
                <area><areaDesc>Interior de Pontevedra</areaDesc><polygon>{$polygon}</polygon></area>
            </info>
            XML;

        return '<?xml version="1.0" encoding="UTF-8"?><alert xmlns="urn:oasis:names:tc:emergency:cap:1.2">'
            .$info('es-ES').$info('en-GB').'</alert>';
    }

    /**
     * @param  list<array<string, string>>  $ipma
     * @param  array<string, int>  $fire  município => classe
     * @param  list<string>  $aemet
     */
    private function sources(array $ipma = [], array $fire = [], array $aemet = []): void
    {
        $archive = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/cap/todos.tar.gz';
        $local = array_map(fn (int $class) => ['data' => ['rcm' => $class]], $fire);

        Http::fake([
            'api.ipma.pt/*warnings_www.json' => Http::response($ipma),
            'api.ipma.pt/*rcm-d0.json' => Http::response(['dataPrev' => '2026-07-10', 'local' => []]),
            'api.ipma.pt/*rcm-d1.json' => Http::response(['dataPrev' => '2026-07-11', 'local' => $local]),
            'api.ipma.pt/*rcm-d2.json' => Http::response(['dataPrev' => '2026-07-12', 'local' => []]),
            self::FEED => Http::response('<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><entry><link href="'.$archive.'"/></entry></feed>'),
            $archive => Http::response($this->tar($aemet ?: [$this->cap('CO;Costeros', 'verde', '1,1 1,2 2,2 1,1')])),
        ]);
    }

    /**
     * @param  list<string>  $files
     */
    private function tar(array $files): string
    {
        $path = sys_get_temp_dir().'/aemet-'.uniqid().'.tar';
        $tar = new PharData($path);
        foreach ($files as $i => $xml) {
            $tar->addFromString("aviso-{$i}.xml", $xml);
        }
        unset($tar);
        $bytes = (string) gzencode((string) file_get_contents($path));
        unlink($path);

        return $bytes;
    }

    /**
     * @return TestResponse<Response>
     */
    private function alerts(float $lon, float $lat, string $date): TestResponse
    {
        $track = Track::factory()->along([[$lon, $lat, 50], [$lon + 0.02, $lat, 50]])->create(['distance_m' => 1700]);

        return $this->getJson(route('tracks.weather', [$track, 'dia' => $date]))->assertOk();
    }
}
