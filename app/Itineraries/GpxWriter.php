<?php

namespace App\Itineraries;

use XMLWriter;

/**
 * Escreve um GPX 1.1 com um <trk> por track da rota.
 */
class GpxWriter
{
    /**
     * @param  list<array{name: string, type: string, coordinates: list<list<float>>}>  $tracks
     * @param  bool  $creditOsm  traçado do OpenStreetMap: a ODbL pede atribuição e licença
     */
    public function write(string $name, array $tracks, bool $creditOsm = false): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');

        $xml->startElement('gpx');
        $xml->writeAttribute('version', '1.1');
        $xml->writeAttribute('creator', 'james');
        $xml->writeAttribute('xmlns', 'http://www.topografix.com/GPX/1/1');

        $xml->startElement('metadata');
        $xml->writeElement('name', $name);
        if ($creditOsm) {
            $xml->startElement('copyright');
            $xml->writeAttribute('author', 'OpenStreetMap contributors');
            $xml->writeElement('license', 'https://www.openstreetmap.org/copyright');
            $xml->endElement();
        }
        $xml->endElement();

        foreach ($tracks as $track) {
            $xml->startElement('trk');
            $xml->writeElement('name', $track['name']);
            $xml->writeElement('type', $track['type']);
            $xml->startElement('trkseg');

            foreach ($track['coordinates'] as $c) {
                $xml->startElement('trkpt');
                $xml->writeAttribute('lat', sprintf('%.7F', $c[1]));
                $xml->writeAttribute('lon', sprintf('%.7F', $c[0]));
                if (isset($c[2])) {
                    $xml->writeElement('ele', sprintf('%.1F', $c[2]));
                }
                $xml->endElement();
            }

            $xml->endElement();
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }
}
