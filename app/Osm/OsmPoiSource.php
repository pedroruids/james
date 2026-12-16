<?php

namespace App\Osm;

use App\Models\Itinerary;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

    /** Etiquetas que interessam (para o Overpass). */
    private const FILTERS = [
        'tourism~"^(hostel|guest_house|hotel|motel|apartment|camp_site|viewpoint|museum)$"',
        'amenity~"^(restaurant|fast_food|cafe|bar|pub|drinking_water|water_point|fountain|place_of_worship|pharmacy|hospital|clinic|doctors|atm|bus_station)$"',
        'shop~"^(supermarket|convenience|bakery|greengrocer|bicycle)$"',
        'historic~"^(monument|castle|ruins|archaeological_site|fort|tower|bridge|manor|cross|wayside_cross)$"',
        'natural=spring',
        'railway=station',
    ];

    public function __construct(
        private readonly string $overpassUrl = 'https://overpass-api.de/api/interpreter',
        private readonly string $apiUrl = 'https://api.openstreetmap.org/api/0.6',
        private readonly int $pauseMs = 1000,
    ) {}

    /**
     * @param  (Closure(string): void)|null  $progress
     * @return list<OsmFeature>
     */
    public function viaOverpass(Itinerary $itinerary, ?Closure $progress = null): array
    {
        $features = [];

        foreach ($this->legBoxes($itinerary) as $i => [$s, $w, $n, $e]) {
            $progress?->__invoke('Etapa '.($i + 1).'…');
            $box = sprintf('%.5F,%.5F,%.5F,%.5F', $s, $w, $n, $e);
            $parts = implode('', array_map(fn (string $f) => "nwr[{$f}]({$box});", self::FILTERS));

            $response = Http::timeout(180)->withUserAgent(self::USER_AGENT)->asForm()
                ->post($this->overpassUrl, ['data' => "[out:xml][timeout:120];({$parts});out center tags;"]);

            array_push($features, ...OsmFeature::fromXml($this->body($response, 'Overpass')));
            $this->pause();
        }

        return $features;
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
            array_push($features, ...$this->apiBox($tile, 0));
        }

        return $features;
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $box  [oeste, sul, este, norte]
     * @return list<OsmFeature>
     */
    private function apiBox(array $box, int $depth): array
    {
        $response = Http::timeout(120)->withUserAgent(self::USER_AGENT)
            ->get($this->apiUrl.'/map', ['bbox' => sprintf('%.5F,%.5F,%.5F,%.5F', ...$box)]);
        $this->pause();

        // 400: demasiados nós (cidades). Dividimos em quatro.
        if ($response->status() === 400 && $depth < 3) {
            [$w, $s, $e, $n] = $box;
            $mx = ($w + $e) / 2;
            $my = ($s + $n) / 2;

            return [
                ...$this->apiBox([$w, $s, $mx, $my], $depth + 1),
                ...$this->apiBox([$mx, $s, $e, $my], $depth + 1),
                ...$this->apiBox([$w, $my, $mx, $n], $depth + 1),
                ...$this->apiBox([$mx, $my, $e, $n], $depth + 1),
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
