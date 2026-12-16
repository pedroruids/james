<?php

namespace App\Pois;

use App\Osm\OsmFeature;

/**
 * Traduz as etiquetas do OpenStreetMap para as categorias de POI do james.
 *
 * @phpstan-type MappedPoi array{category: string, name: string, address: ?string, website: ?string, phone: ?string, opening_hours: ?string, stamps: bool}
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

    /** @var list<string> */
    private const LODGING = ['hostel', 'guest_house', 'hotel', 'motel', 'apartment', 'chalet'];

    /**
     * Um hostel só é albergue de peregrinos se o disser: no nome (albergue,
     * peregrinos, pilgrims...) ou nas etiquetas. Os hostels da cidade ficam
     * como alojamento.
     *
     * @param  array<string, string>  $tags
     */
    public static function forPilgrims(array $tags): bool
    {
        foreach (['pilgrimage', 'pilgrims', 'pilgrim'] as $key) {
            if (in_array($tags[$key] ?? null, ['yes', 'only'], true)) {
                return true;
            }
        }
        if (in_array($tags['hostel'] ?? null, ['pilgrim', 'pilgrims'], true)) {
            return true;
        }

        $names = implode(' ', array_filter([$tags['name'] ?? null, $tags['name:pt'] ?? null, $tags['official_name'] ?? null]));

        return (bool) preg_match('/\b(albergue|aubergue|alberg)\b|peregrin|pelegrin|pilgrim/iu', $names);
    }

    /**
     * @param  array<string, string>  $tags
     */
    public static function stamps(string $category, array $tags): bool
    {
        return in_array($category, ['albergue', 'carimbo'], true)
            || in_array($tags['stamp'] ?? null, ['yes', 'pilgrim'], true);
    }

    public static function category(OsmFeature $feature): ?string
    {
        $t = $feature->tags;
        $amenity = $t['amenity'] ?? null;
        $tourism = $t['tourism'] ?? null;
        $shop = $t['shop'] ?? null;
        $historic = $t['historic'] ?? null;

        if (in_array($tourism, ['hostel', 'guest_house'], true) && self::forPilgrims($t)) {
            return 'albergue';
        }
        if ($tourism === 'information' && in_array($t['information'] ?? null, ['office', 'visitor_centre'], true) && self::forPilgrims($t)) {
            return 'carimbo'; // posto de turismo / oficina do peregrino
        }

        if (($t['drinking_water'] ?? null) === 'no') {
            // Fontes marcadas como "não potável" não entram.
            if (in_array($amenity, ['drinking_water', 'fountain', 'water_point'], true) || ($t['natural'] ?? null) === 'spring') {
                return null;
            }
        }

        return match (true) {
            in_array($tourism, self::LODGING, true) => 'alojamento',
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
            'stamps' => self::stamps($category, $t),
        ];
    }
}
