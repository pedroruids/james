<?php

namespace App\Pois;

use App\Osm\OsmFeature;

/**
 * Traduz as etiquetas do OpenStreetMap para as categorias de POI do james.
 *
 * @phpstan-type MappedPoi array{category: string, name: string, address: ?string, website: ?string, phone: ?string, opening_hours: ?string}
 */
class OsmPoiMapper
{
    /**
     * Categorias cujos pontos sem nome ainda valem a pena (uma fonte é uma fonte).
     *
     * @var array<string, string>
     */
    private const UNNAMED = [
        'agua' => 'Fonte',
        'miradouro' => 'Miradouro',
        'multibanco' => 'Multibanco',
    ];

    public static function category(OsmFeature $feature): ?string
    {
        $t = $feature->tags;
        $amenity = $t['amenity'] ?? null;
        $tourism = $t['tourism'] ?? null;
        $shop = $t['shop'] ?? null;
        $historic = $t['historic'] ?? null;

        if ($tourism === 'hostel' || ($t['pilgrimage'] ?? null) === 'yes' && in_array($tourism, ['guest_house', 'hostel'], true)) {
            return 'albergue';
        }

        if (($t['drinking_water'] ?? null) === 'no') {
            // Fontes marcadas como "não potável" não entram.
            if (in_array($amenity, ['drinking_water', 'fountain', 'water_point'], true) || ($t['natural'] ?? null) === 'spring') {
                return null;
            }
        }

        return match (true) {
            in_array($tourism, ['guest_house', 'hotel', 'motel', 'apartment', 'chalet'], true) => 'alojamento',
            $tourism === 'camp_site' => 'parque-campismo',
            in_array($amenity, ['restaurant', 'fast_food'], true) => 'restaurante',
            in_array($amenity, ['cafe', 'bar', 'pub'], true) => 'cafe',
            in_array($shop, ['supermarket', 'convenience', 'bakery', 'greengrocer'], true) => 'mercearia',
            $amenity === 'drinking_water',
            $amenity === 'water_point',
            in_array($amenity, ['fountain'], true) && ($t['drinking_water'] ?? null) === 'yes',
            ($t['natural'] ?? null) === 'spring' && ($t['drinking_water'] ?? null) === 'yes' => 'agua',
            $amenity === 'place_of_worship' => 'igreja',
            in_array($historic, ['monument', 'castle', 'ruins', 'archaeological_site', 'fort', 'tower', 'bridge', 'manor', 'cross', 'wayside_cross'], true) => 'monumento',
            $tourism === 'viewpoint' => 'miradouro',
            $tourism === 'museum' => 'museu',
            $amenity === 'pharmacy' => 'farmacia',
            in_array($amenity, ['hospital', 'clinic', 'doctors'], true) => 'saude',
            $shop === 'bicycle' => 'oficina-bicicletas',
            $amenity === 'atm' => 'multibanco',
            ($t['railway'] ?? null) === 'station', $amenity === 'bus_station' => 'transportes',
            default => null,
        };
    }

    /**
     * @return MappedPoi|null
     */
    public static function map(OsmFeature $feature): ?array
    {
        $category = self::category($feature);
        if ($category === null) {
            return null;
        }

        $t = $feature->tags;
        $name = trim($t['name:pt'] ?? $t['name'] ?? '');

        if ($name === '') {
            $name = self::UNNAMED[$category] ?? '';
        }
        if ($name === '') {
            return null;
        }

        $street = trim(($t['addr:street'] ?? '').' '.($t['addr:housenumber'] ?? ''));
        $place = $t['addr:city'] ?? $t['addr:place'] ?? null;
        $address = trim(implode(', ', array_filter([$street, $place])));

        $website = $t['website'] ?? $t['contact:website'] ?? null;
        if ($website !== null && ! preg_match('#^https?://#i', $website)) {
            $website = 'https://'.$website;
        }

        $phone = $t['phone'] ?? $t['contact:phone'] ?? null;
        if ($phone !== null) {
            $phone = trim(explode(';', $phone)[0]);
        }

        return [
            'category' => $category,
            'name' => mb_substr($name, 0, 250),
            'address' => $address !== '' ? mb_substr($address, 0, 250) : null,
            'website' => $website !== null && filter_var($website, FILTER_VALIDATE_URL) ? mb_substr($website, 0, 250) : null,
            'phone' => $phone !== null && $phone !== '' ? mb_substr($phone, 0, 32) : null,
            'opening_hours' => isset($t['opening_hours']) ? mb_substr($t['opening_hours'], 0, 500) : null,
        ];
    }
}
