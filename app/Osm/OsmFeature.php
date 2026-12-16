<?php

namespace App\Osm;

use RuntimeException;
use SimpleXMLElement;

/**
 * Um elemento do OpenStreetMap com etiquetas e uma posição (o nó, ou o
 * centro de uma via, por exemplo um edifício).
 */
final readonly class OsmFeature
{
    /**
     * @param  array<string, string>  $tags
     */
    public function __construct(
        public string $type,
        public int $id,
        public float $lat,
        public float $lon,
        public array $tags,
    ) {}

    public function ref(): string
    {
        return "osm:{$this->type}/{$this->id}";
    }

    /**
     * Lê o XML da API do OSM (/map) ou do Overpass (com `out center`).
     * Só devolve elementos com etiquetas.
     *
     * @return list<self>
     */
    public static function fromXml(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_use_internal_errors($previous);

        if (! $doc instanceof SimpleXMLElement) {
            throw new RuntimeException('XML do OpenStreetMap inválido.');
        }

        $features = [];
        /** @var array<string, array{0: float, 1: float}> $nodes */
        $nodes = [];

        foreach ($doc->node as $node) {
            $lat = (float) $node['lat'];
            $lon = (float) $node['lon'];
            $nodes[(string) $node['id']] = [$lat, $lon];

            $tags = self::tags($node);
            if ($tags !== []) {
                $features[] = new self('node', (int) $node['id'], $lat, $lon, $tags);
            }
        }

        foreach ($doc->way as $way) {
            $tags = self::tags($way);
            if ($tags === []) {
                continue;
            }

            if (isset($way->center)) {
                $features[] = new self('way', (int) $way['id'], (float) $way->center['lat'], (float) $way->center['lon'], $tags);

                continue;
            }

            // Sem centro calculado: média dos nós (chega para um edifício).
            $lat = $lon = 0.0;
            $count = 0;
            foreach ($way->nd as $nd) {
                $point = $nodes[(string) $nd['ref']] ?? null;
                if ($point !== null) {
                    $lat += $point[0];
                    $lon += $point[1];
                    $count++;
                }
            }

            if ($count > 0) {
                $features[] = new self('way', (int) $way['id'], $lat / $count, $lon / $count, $tags);
            }
        }

        return $features;
    }

    /**
     * @return array<string, string>
     */
    private static function tags(SimpleXMLElement $element): array
    {
        $tags = [];
        foreach ($element->tag as $tag) {
            $tags[(string) $tag['k']] = (string) $tag['v'];
        }

        return $tags;
    }
}
