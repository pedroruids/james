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
 * Lê TCX (Garmin Training Center), o formato de muitas atividades antigas no
 * arquivo do Strava. Ignora pontos sem posição (treinos em interior).
 */
class TcxParser implements TrackParser
{
    public function parse(string $contents): ParsedTrack
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            // O Strava exporta TCX com espaços antes da declaração XML, o que é inválido.
            $contents = ltrim($contents);
            $loaded = $contents !== '' && $doc->loadXML($contents, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $doc->documentElement;

        if (! $loaded || $root === null || $root->localName !== 'TrainingCenterDatabase') {
            throw new TrackParseException('O ficheiro não é um TCX válido.');
        }

        $points = [];
        foreach ($root->getElementsByTagNameNS('*', 'Trackpoint') as $node) {
            $point = $this->point($node);
            if ($point !== null) {
                $points[] = $point;
            }
        }

        if (count($points) < 2) {
            throw new TrackParseException('O TCX não tem pontos GPS suficientes.');
        }

        return new ParsedTrack('tcx', $points);
    }

    private function point(DOMElement $node): ?TrackPoint
    {
        $lat = $this->text($node, 'LatitudeDegrees');
        $lon = $this->text($node, 'LongitudeDegrees');

        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        $elevation = $this->text($node, 'AltitudeMeters');
        $time = $this->text($node, 'Time');
        $heartRate = $this->text($node, 'HeartRateBpm');

        try {
            $time = $time !== null ? new DateTimeImmutable($time) : null;
        } catch (Throwable) {
            $time = null;
        }

        return new TrackPoint(
            lat: (float) $lat,
            lon: (float) $lon,
            elevation: is_numeric($elevation) ? (float) $elevation : null,
            time: $time,
            heartRate: is_numeric($heartRate) ? (int) $heartRate : null,
        );
    }

    private function text(DOMElement $parent, string $tag): ?string
    {
        $value = trim((string) $parent->getElementsByTagNameNS('*', $tag)->item(0)?->textContent);

        return $value !== '' ? $value : null;
    }
}
