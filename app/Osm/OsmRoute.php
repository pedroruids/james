<?php

namespace App\Osm;

use App\Tracks\TrackPoint;
use App\Tracks\TrackStatistics;
use RuntimeException;
use SimpleXMLElement;

/**
 * Uma relação "route" do OpenStreetMap (por exemplo um Caminho de Santiago)
 * transformada numa linha contínua, a partir da resposta de
 * /api/0.6/relation/{id}/full.
 */
class OsmRoute
{
    /** Saltos maiores do que isto (m) entre vias seguidas contam como falhas no traçado. */
    public const GAP_M = 200.0;

    /**
     * @param  array<string, string>  $tags
     * @param  list<list<array{0: float, 1: float}>>  $ways  vias pela ordem da relação, [lon, lat]
     */
    public function __construct(
        public readonly int $id,
        public readonly array $tags,
        public readonly array $ways,
    ) {}

    public static function fromXml(string $xml, int $relationId): self
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_use_internal_errors($previous);

        if (! $doc instanceof SimpleXMLElement) {
            throw new RuntimeException('XML do OpenStreetMap inválido.');
        }

        /** @var array<string, array{0: float, 1: float}> $nodes */
        $nodes = [];
        foreach ($doc->node as $node) {
            $nodes[(string) $node['id']] = [(float) $node['lon'], (float) $node['lat']];
        }

        /** @var array<string, list<string>> $wayNodes */
        $wayNodes = [];
        foreach ($doc->way as $way) {
            $refs = [];
            foreach ($way->nd as $nd) {
                $refs[] = (string) $nd['ref'];
            }
            $wayNodes[(string) $way['id']] = $refs;
        }

        $relation = null;
        foreach ($doc->relation as $candidate) {
            if ((int) $candidate['id'] === $relationId) {
                $relation = $candidate;
            }
        }

        if ($relation === null) {
            throw new RuntimeException("A relação {$relationId} não está no ficheiro.");
        }

        $tags = [];
        foreach ($relation->tag as $tag) {
            $tags[(string) $tag['k']] = (string) $tag['v'];
        }

        $ways = [];
        foreach ($relation->member as $member) {
            $role = (string) $member['role'];
            if ((string) $member['type'] !== 'way' || ! in_array($role, ['', 'forward', 'backward', 'main'], true)) {
                continue;
            }

            $coords = [];
            foreach ($wayNodes[(string) $member['ref']] ?? [] as $ref) {
                if (isset($nodes[$ref])) {
                    $coords[] = $nodes[$ref];
                }
            }

            if (count($coords) >= 2) {
                $ways[] = $coords;
            }
        }

        return new self($relationId, $tags, $ways);
    }

    /**
     * Junta as vias numa só linha, virando cada uma para continuar onde
     * acabou a anterior.
     *
     * @return array{coordinates: list<array{0: float, 1: float}>, gaps: int}
     */
    public function chain(): array
    {
        if ($this->ways === []) {
            return ['coordinates' => [], 'gaps' => 0];
        }

        $first = $this->ways[0];
        $second = $this->ways[1] ?? null;

        // A primeira via vira para o lado que liga à segunda.
        if ($second !== null) {
            if (self::toWay($first[0], $second) < self::toWay($first[count($first) - 1], $second)) {
                $first = array_reverse($first);
            }
        }

        $line = $first;
        $gaps = 0;

        foreach (array_slice($this->ways, 1) as $way) {
            $end = $line[count($line) - 1];
            $toStart = self::distance($end, $way[0]);
            $toEnd = self::distance($end, $way[count($way) - 1]);

            if ($toEnd < $toStart) {
                $way = array_reverse($way);
            }

            if (min($toStart, $toEnd) > self::GAP_M) {
                $gaps++;
            }

            if (self::distance($end, $way[0]) < 0.5) {
                array_shift($way);
            }

            array_push($line, ...$way);
        }

        return ['coordinates' => $line, 'gaps' => $gaps];
    }

    /**
     * Distância de um ponto à ponta mais próxima de uma via.
     *
     * @param  array{0: float, 1: float}  $point
     * @param  list<array{0: float, 1: float}>  $way
     */
    private static function toWay(array $point, array $way): float
    {
        return min(self::distance($point, $way[0]), self::distance($point, $way[count($way) - 1]));
    }

    /**
     * @param  array{0: float, 1: float}  $a
     * @param  array{0: float, 1: float}  $b
     */
    public static function distance(array $a, array $b): float
    {
        return TrackStatistics::haversine(
            new TrackPoint(lat: $a[1], lon: $a[0]),
            new TrackPoint(lat: $b[1], lon: $b[0]),
        );
    }
}
