<?php

namespace Tests\Unit\Pois;

use App\Osm\OsmFeature;
use App\Pois\OsmPoiMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OsmPoiMapperTest extends TestCase
{
    /**
     * @param  array<string, string>  $tags
     */
    private function feature(array $tags): OsmFeature
    {
        return new OsmFeature('node', 1, 41.0, -8.6, $tags);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: ?string, 2: bool}>
     */
    public static function places(): array
    {
        return [
            'albergue pelo nome' => [['tourism' => 'hostel', 'name' => 'Albergue de Peregrinos de Tui'], 'albergue', true],
            'albergue galego' => [['tourism' => 'hostel', 'name' => 'Albergue de Pelegrins'], 'albergue', true],
            'casa de peregrinos' => [['tourism' => 'guest_house', 'name' => 'Casa do Peregrino'], 'albergue', true],
            'albergue pelas etiquetas' => [['tourism' => 'hostel', 'name' => 'Casa Fernanda', 'pilgrimage' => 'yes'], 'albergue', true],
            'hostel da cidade' => [['tourism' => 'hostel', 'name' => 'Cats Hostel Porto'], 'alojamento', false],
            'hotel com peregrino no nome' => [['tourism' => 'hotel', 'name' => 'Hotel O Peregrino'], 'alojamento', false],
            'albergaria não é albergue' => [['tourism' => 'guest_house', 'name' => 'Albergaria São Bento'], 'alojamento', false],
            'oficina do peregrino' => [['tourism' => 'information', 'information' => 'office', 'name' => 'Oficina do Peregrino'], 'carimbo', true],
            'painel do caminho' => [['tourism' => 'information', 'information' => 'board', 'name' => 'Rota dos Peregrinos'], null, false],
            'café que carimba' => [['amenity' => 'cafe', 'name' => 'Café Central', 'stamp' => 'yes'], 'cafe', true],
            'igreja' => [['amenity' => 'place_of_worship', 'name' => 'Igreja Matriz'], 'igreja', false],
        ];
    }

    /**
     * @param  array<string, string>  $tags
     */
    #[DataProvider('places')]
    public function test_classifies_places_for_pilgrims(array $tags, ?string $category, bool $stamps): void
    {
        $mapped = OsmPoiMapper::map($this->feature($tags));

        $this->assertSame($category, $mapped['category'] ?? null);
        $this->assertSame($stamps, $mapped['stamps'] ?? false);
    }
}
