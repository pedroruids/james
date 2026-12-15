<?php

namespace Database\Seeders;

use App\Models\PoiCategory;
use Illuminate\Database\Seeder;

class PoiCategorySeeder extends Seeder
{
    /**
     * Categorias base, pensadas a partir dos Caminhos de Santiago:
     * onde dormir, comer, beber, o que ver e que serviços há.
     */
    public function run(): void
    {
        $categories = [
            // dormir
            ['albergue', 'Albergue', 'dormir', 'bed-double'],
            ['alojamento', 'Alojamento', 'dormir', 'hotel'],
            ['parque-campismo', 'Parque de campismo', 'dormir', 'tent'],
            // comer e beber
            ['restaurante', 'Restaurante', 'comer', 'utensils'],
            ['cafe', 'Café / bar', 'comer', 'coffee'],
            ['mercearia', 'Mercearia / supermercado', 'comer', 'shopping-basket'],
            ['agua', 'Fonte / água potável', 'comer', 'droplet'],
            // ver
            ['monumento', 'Monumento', 'ver', 'landmark'],
            ['igreja', 'Igreja / capela', 'ver', 'church'],
            ['miradouro', 'Miradouro', 'ver', 'mountain'],
            ['museu', 'Museu', 'ver', 'building-2'],
            // serviços
            ['carimbo', 'Carimbo da credencial', 'servicos', 'stamp'],
            ['farmacia', 'Farmácia', 'servicos', 'pill'],
            ['saude', 'Centro de saúde', 'servicos', 'hospital'],
            ['oficina-bicicletas', 'Oficina de bicicletas', 'servicos', 'wrench'],
            ['multibanco', 'Multibanco', 'servicos', 'banknote'],
            ['transportes', 'Transportes', 'servicos', 'bus'],
        ];

        foreach ($categories as [$slug, $name, $group, $icon]) {
            PoiCategory::updateOrCreate(['slug' => $slug], compact('name', 'group', 'icon'));
        }
    }
}
