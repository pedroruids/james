<?php

namespace App\Tracks\Parsers;

use App\Tracks\ParsedTrack;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use Throwable;

/**
 * Lê GPX 1.0/1.1 (com ou sem namespace). Usa os pontos de <trk>; se não
 * houver, usa <rte> (rotas planeadas exportadas por alguns editores).
 */
class GpxParser implements TrackParser
{
    public function parse(string $contents): ParsedTrack
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            // LIBXML_NONET: nunca ir buscar entidades externas à rede.
            $loaded = $contents !== '' && $doc->loadXML($contents, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $doc->documentElement;

        if (! $loaded || $root === null || strtolower($root->localName) !== 'gpx') {
            throw new TrackParseException('O ficheiro não é um GPX válido.');
        }

        $points = $this->points($root, 'trkpt') ?: $this->points($root, 'rtept');

        if (count($points) < 2) {
            throw new TrackParseException('O GPX não tem pontos de trilho suficientes.');
        }

        $name = $this->childText($this->first($root, 'trk'), 'name')
            ?? $this->childText($this->first($root, 'rte'), 'name')
            ?? $this->childText($this->first($root, 'metadata'), 'name');

        $description = $this->childText($this->first($root, 'trk'), 'desc')
            ?? $this->childText($this->first($root, 'metadata'), 'desc');

        return new ParsedTrack('gpx', $points, $name, $description);
    }

    /**
     * @return list<TrackPoint>
     */
    private function points(DOMElement $root, string $tag): array
    {
        $points = [];

        foreach ($root->getElementsByTagNameNS('*', $tag) as $pt) {
            $lat = $pt->getAttribute('lat');
            $lon = $pt->getAttribute('lon');

            if (! is_numeric($lat) || ! is_numeric($lon)) {
                continue;
            }

            $ele = $this->childText($pt, 'ele');
            $time = $this->childText($pt, 'time');
            $hr = $this->descendantText($pt, 'hr');

            try {
                $time = $time !== null ? new DateTimeImmutable($time) : null;
            } catch (Throwable) {
                $time = null;
            }

            $points[] = new TrackPoint(
                lat: (float) $lat,
                lon: (float) $lon,
                elevation: is_numeric($ele) ? (float) $ele : null,
                time: $time,
                heartRate: is_numeric($hr) ? (int) $hr : null, // extensões Garmin
            );
        }

        return $points;
    }

    private function first(DOMElement $parent, string $tag): ?DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $tag) {
                return $child;
            }
        }

        return null;
    }

    private function childText(?DOMElement $parent, string $tag): ?string
    {
        $value = $parent ? trim((string) $this->first($parent, $tag)?->textContent) : '';

        return $value !== '' ? $value : null;
    }

    private function descendantText(DOMElement $parent, string $tag): ?string
    {
        $node = $parent->getElementsByTagNameNS('*', $tag)->item(0);
        $value = trim((string) $node?->textContent);

        return $value !== '' ? $value : null;
    }
}
