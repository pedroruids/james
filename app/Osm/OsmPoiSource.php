<?php

namespace App\Osm;

use App\Models\Itinerary;
use App\Models\Track;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Vai buscar ao OpenStreetMap os elementos à volta do traçado de uma rota:
 * pelo Overpass (o normal), ou pela API principal em mosaicos pequenos
 * quando o Overpass não está acessível.
 */
class OsmPoiSource
{
    /** Lado (graus) dos mosaicos pedidos à API principal. */
    public const TILE = 0.05;

    /** Margem (graus, ~400 m) para incluir o mosaico vizinho. */
    private const EDGE = 0.004;

    private const USER_AGENT = 'james/1.0 (plataforma de trilhos)';

    /** Tentativas por pedido quando o serviço está ocupado (429, 502–504) ou a ligação cai. */
    private const ATTEMPTS = 6;

    /** Espera máxima (s) entre tentativas, mesmo que o Retry-After peça mais. */
    private const MAX_WAIT_S = 300;

    /** Pasta (disco local) com as respostas do Overpass já recebidas, uma por etapa. */
    private const CACHE = 'osm-overpass';

    /** Dias durante os quais uma resposta guardada ainda serve. */
    private const CACHE_DAYS = 7;

    /** Etiquetas que interessam (para o Overpass). */
    private const FILTERS = [
        'tourism~"^(hostel|guest_house|hotel|motel|apartment|camp_site|viewpoint|museum)$"',
        'amenity~"^(restaurant|fast_food|cafe|bar|pub|drinking_water|water_point|fountain|place_of_worship|pharmacy|hospital|clinic|doctors|atm|bus_station)$"',
        'shop~"^(supermarket|convenience|bakery|greengrocer|bicycle)$"',
        'historic~"^(monument|castle|ruins|archaeological_site|fort|tower|bridge|manor|cross|wayside_cross)$"',
        'natural=spring',
        'railway=station',
    ];

    /** Pedido com a pessoa à espera: segundos por resposta. */
    private const QUICK_TIMEOUT_S = 22;

    /** Voltas aos servidores num pedido rápido: "ocupado" vem logo, e passados segundos já respondem. */
    private const QUICK_ROUNDS = 4;

    /** Passado este tempo (s), não se começa outra tentativa. */
    private const QUICK_BUDGET_S = 30;

    /** Num pedido rápido, o trilho vai em caixas deste comprimento (m), para não pedir o que fica longe. */
    private const QUICK_PIECE_M = 10_000;

    /**
     * @param  non-empty-list<string>  $overpassUrls  Servidores do Overpass, por ordem de preferência.
     */
    public function __construct(
        private readonly array $overpassUrls = ['https://overpass.private.coffee/api/interpreter', 'https://overpass-api.de/api/interpreter'],
        private readonly string $apiUrl = 'https://api.openstreetmap.org/api/0.6',
        private readonly int $pauseMs = 1000,
    ) {}

    /**
     * Cada etapa recebida fica guardada em disco: se o Overpass falhar a meio,
     * a tentativa seguinte só pede as que faltam. `forget()` apaga-as no fim.
     *
     * @param  (Closure(string): void)|null  $progress
     * @return list<OsmFeature>
     */
    public function viaOverpass(Itinerary $itinerary, ?Closure $progress = null): array
    {
        $features = [];

        foreach ($this->overpassQueries($itinerary) as $i => $query) {
            $progress?->__invoke('Etapa '.($i + 1).'…');
            $xml = $this->cached($query);

            if ($xml === null) {
                $response = $this->send(fn (int $attempt) => Http::timeout(180)->withUserAgent(self::USER_AGENT)->asForm()
                    ->post($this->overpassUrls[($attempt - 1) % count($this->overpassUrls)], ['data' => $query]), $progress);
                $xml = $this->body($response, 'Overpass');
                $this->assertComplete($xml);
                Storage::disk('local')->put($this->cachePath($query), $xml);
                $this->pause();
            }

            array_push($features, ...OsmFeature::fromXml($xml));
        }

        return $features;
    }

    /**
     * O mesmo, num só pedido e a insistir pouco: é para quem está à espera na página.
     *
     * @return list<OsmFeature>
     */
    public function around(Track $track, float $marginM): array
    {
        $filters = '';
        foreach ($this->pieceBoxes($track, $marginM) as $box) {
            $area = sprintf('%.5F,%.5F,%.5F,%.5F', ...$box);
            $filters .= implode('', array_map(fn (string $f) => "nwr[{$f}]({$area});", self::FILTERS));
        }
        $query = '[out:xml][timeout:'.(self::QUICK_TIMEOUT_S - 2)."];({$filters});out center tags;";
        $problem = 'Overpass sem resposta.';

        $deadline = microtime(true) + self::QUICK_BUDGET_S;

        for ($round = 1; $round <= self::QUICK_ROUNDS; $round++) {
            foreach ($this->overpassUrls as $url) {
                if (microtime(true) > $deadline) {
                    break 2;
                }

                try {
                    $xml = $this->body(Http::connectTimeout(5)->timeout(self::QUICK_TIMEOUT_S)->withUserAgent(self::USER_AGENT)
                        ->asForm()->post($url, ['data' => $query]), 'Overpass');
                    $this->assertComplete($xml);

                    return OsmFeature::fromXml($xml);
                } catch (ConnectionException|RuntimeException $e) {
                    $problem = $e->getMessage();
                }
            }

            if ($this->pauseMs > 0 && $round < self::QUICK_ROUNDS) {
                sleep(5);
            }
        }

        throw new RuntimeException($problem);
    }

    /**
     * Caixas [sul, oeste, norte, este] à volta de cada pedaço do trilho.
     *
     * @return list<array{0: float, 1: float, 2: float, 3: float}>
     */
    private function pieceBoxes(Track $track, float $marginM): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT ST_YMin(e) - m.lat AS s, ST_XMin(e) - m.lat / cos(radians(ST_YMax(e))) AS w,
                ST_YMax(e) + m.lat AS n, ST_XMax(e) + m.lat / cos(radians(ST_YMax(e))) AS e
            FROM (SELECT ST_Force2D(geom) AS line, GREATEST(1, ceil(distance_m / ?))::int AS parts FROM tracks WHERE id = ?) t
            CROSS JOIN LATERAL generate_series(0, t.parts - 1) AS i
            CROSS JOIN LATERAL (SELECT Box2D(ST_LineSubstring(t.line, i::float8 / t.parts, (i + 1)::float8 / t.parts)) AS e) b
            CROSS JOIN (SELECT ?::float8 / 110000 AS lat) m
            ORDER BY i
            SQL, [self::QUICK_PIECE_M, $track->id, $marginM]);

        return array_values(array_map(fn ($r) => [(float) $r->s, (float) $r->w, (float) $r->n, (float) $r->e], $rows));
    }

    /** Sem tempo ou memória, o Overpass responde 200 com os dados a meio e um aviso. */
    private function assertComplete(string $xml): void
    {
        if (preg_match('~<remark>\s*(runtime error[^<]*)~', $xml, $m) === 1) {
            throw new RuntimeException('Overpass: '.trim($m[1]).'.');
        }
    }

    /** Apaga as respostas do Overpass guardadas para esta rota (já importadas). */
    public function forget(Itinerary $itinerary): void
    {
        Storage::disk('local')->delete(array_map($this->cachePath(...), $this->overpassQueries($itinerary)));
    }

    /**
     * Um pedido ao Overpass por etapa.
     *
     * @return list<string>
     */
    private function overpassQueries(Itinerary $itinerary): array
    {
        return array_map(function (array $leg) {
            $box = sprintf('%.5F,%.5F,%.5F,%.5F', ...$leg);
            $parts = implode('', array_map(fn (string $f) => "nwr[{$f}]({$box});", self::FILTERS));

            return "[out:xml][timeout:120];({$parts});out center tags;";
        }, $this->legBoxes($itinerary));
    }

    private function cachePath(string $query): string
    {
        return self::CACHE.'/'.sha1($query).'.xml';
    }

    private function cached(string $query): ?string
    {
        $disk = Storage::disk('local');
        $path = $this->cachePath($query);

        return $disk->exists($path) && $disk->lastModified($path) > now()->subDays(self::CACHE_DAYS)->getTimestamp()
            ? $disk->get($path)
            : null;
    }

    /**
     * @param  (Closure(string): void)|null  $progress
     * @return list<OsmFeature>
     */
    public function viaApi(Itinerary $itinerary, ?Closure $progress = null): array
    {
        $tiles = $this->tiles($itinerary);
        $features = [];

        foreach (array_values($tiles) as $i => $tile) {
            $progress?->__invoke(sprintf('Mosaico %d de %d…', $i + 1, count($tiles)));
            array_push($features, ...$this->apiBox($tile, 0, $progress));
        }

        return $features;
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $box  [oeste, sul, este, norte]
     * @param  (Closure(string): void)|null  $progress
     * @return list<OsmFeature>
     */
    private function apiBox(array $box, int $depth, ?Closure $progress = null): array
    {
        $response = $this->send(fn () => Http::timeout(120)->withUserAgent(self::USER_AGENT)
            ->get($this->apiUrl.'/map', ['bbox' => sprintf('%.5F,%.5F,%.5F,%.5F', ...$box)]), $progress);
        $this->pause();

        // 400: demasiados nós (cidades). Dividimos em quatro.
        if ($response->status() === 400 && $depth < 3) {
            [$w, $s, $e, $n] = $box;
            $mx = ($w + $e) / 2;
            $my = ($s + $n) / 2;

            return [
                ...$this->apiBox([$w, $s, $mx, $my], $depth + 1, $progress),
                ...$this->apiBox([$mx, $s, $e, $my], $depth + 1, $progress),
                ...$this->apiBox([$w, $my, $mx, $n], $depth + 1, $progress),
                ...$this->apiBox([$mx, $my, $e, $n], $depth + 1, $progress),
            ];
        }

        return OsmFeature::fromXml($this->body($response, 'API do OpenStreetMap'));
    }

    /**
     * Mosaicos (TILE × TILE) por onde passa o traçado, mais os vizinhos
     * quando o traçado passa perto da borda.
     *
     * @return array<string, array{0: float, 1: float, 2: float, 3: float}>
     */
    public function tiles(Itinerary $itinerary): array
    {
        $tiles = [];

        foreach ($this->routePoints($itinerary) as [$lon, $lat]) {
            $x = (int) floor($lon / self::TILE);
            $y = (int) floor($lat / self::TILE);

            foreach ([-1, 0, 1] as $dx) {
                foreach ([-1, 0, 1] as $dy) {
                    $nearX = $dx === 0
                        || ($dx < 0 && $lon - $x * self::TILE < self::EDGE)
                        || ($dx > 0 && ($x + 1) * self::TILE - $lon < self::EDGE);
                    $nearY = $dy === 0
                        || ($dy < 0 && $lat - $y * self::TILE < self::EDGE)
                        || ($dy > 0 && ($y + 1) * self::TILE - $lat < self::EDGE);

                    if ($nearX && $nearY) {
                        $tx = $x + $dx;
                        $ty = $y + $dy;
                        $tiles["{$tx}:{$ty}"] = [
                            round($tx * self::TILE, 5),
                            round($ty * self::TILE, 5),
                            round(($tx + 1) * self::TILE, 5),
                            round(($ty + 1) * self::TILE, 5),
                        ];
                    }
                }
            }
        }

        ksort($tiles);

        return $tiles;
    }

    /**
     * Caixa [sul, oeste, norte, este] de cada etapa, com margem.
     *
     * @return list<array{0: float, 1: float, 2: float, 3: float}>
     */
    private function legBoxes(Itinerary $itinerary): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT ST_YMin(e) - 0.005 AS s, ST_XMin(e) - 0.005 AS w, ST_YMax(e) + 0.005 AS n, ST_XMax(e) + 0.005 AS e
            FROM (
                SELECT ST_Extent(t.geom) AS e, it.position
                FROM itinerary_tracks it JOIN tracks t ON t.id = it.track_id
                WHERE it.itinerary_id = ?
                GROUP BY it.id, it.position
            ) x
            ORDER BY position
            SQL, [$itinerary->id]);

        return array_values(array_map(fn ($r) => [(float) $r->s, (float) $r->w, (float) $r->n, (float) $r->e], $rows));
    }

    /**
     * Pontos do traçado (simplificado a ~50 m).
     *
     * @return list<array{0: float, 1: float}>
     */
    private function routePoints(Itinerary $itinerary): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT ST_X(d.geom) AS lon, ST_Y(d.geom) AS lat
            FROM itinerary_tracks it
            JOIN tracks t ON t.id = it.track_id
            CROSS JOIN LATERAL ST_DumpPoints(ST_Segmentize(ST_Simplify(ST_Force2D(t.geom), 0.0005), 0.004)) AS d
            WHERE it.itinerary_id = ?
            SQL, [$itinerary->id]);

        return array_values(array_map(fn ($r) => [(float) $r->lon, (float) $r->lat], $rows));
    }

    /**
     * Faz o pedido e repete-o, com espera crescente, enquanto o serviço disser que está
     * ocupado (429 com Retry-After, 502–504), o recusar (403, 406) ou a ligação falhar.
     * O pedido recebe o número da tentativa, para poder mudar de servidor.
     *
     * @param  Closure(int): Response  $request
     * @param  (Closure(string): void)|null  $progress
     */
    private function send(Closure $request, ?Closure $progress = null): Response
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $request($attempt);

                if (! in_array($response->status(), [403, 406, 429, 502, 503, 504], true) || $attempt >= self::ATTEMPTS) {
                    return $response;
                }

                $wait = $this->retryWait($attempt, $response->header('Retry-After'));
                $progress?->__invoke("Serviço ocupado ({$response->status()}): nova tentativa daqui a {$wait} s…");
            } catch (ConnectionException $e) {
                if ($attempt >= self::ATTEMPTS) {
                    throw new RuntimeException('Ligação falhou: '.$e->getMessage(), previous: $e);
                }

                $wait = $this->retryWait($attempt, '');
                $progress?->__invoke("Ligação falhou: nova tentativa daqui a {$wait} s…");
            }

            if ($this->pauseMs > 0) {
                sleep($wait);
            }
        }
    }

    private function retryWait(int $attempt, string $retryAfter): int
    {
        $wait = ctype_digit($retryAfter) ? (int) $retryAfter : 15 * 2 ** ($attempt - 1);

        return max(1, min(self::MAX_WAIT_S, $wait));
    }

    private function body(Response $response, string $service): string
    {
        if (! $response->successful()) {
            throw new RuntimeException("{$service} respondeu {$response->status()}.");
        }

        return $response->body();
    }

    private function pause(): void
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }
    }
}
