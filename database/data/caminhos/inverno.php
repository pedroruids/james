<?php

/*
 * Caminho de Inverno, de Ponferrada a Santiago de Compostela, a pé (12 etapas) e de bicicleta (5).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Ponferrada' => [-6.59182, 42.53888],
    'Las Médulas' => [-6.76837, 42.45967],
    'O Barco de Valdeorras' => [-6.98986, 42.41528],
    'A Rúa de Valdeorras' => [-7.11416, 42.39528],
    'Quiroga' => [-7.27452, 42.47626],
    'A Pobra do Brollón' => [-7.39153, 42.55575],
    'Monforte de Lemos' => [-7.51432, 42.52288],
    'Chantada' => [-7.77102, 42.6089],
    'Rodeiro' => [-7.95417, 42.64937],
    'Lalín' => [-8.11226, 42.66148],
    'Silleda' => [-8.24668, 42.69602],
    'Outeiro' => [-8.41716, 42.7684],
    'Santiago de Compostela' => [-8.54452, 42.87989],
];

return [
    'osm_relations' => [1868399, 2164354],
    'name' => 'Caminho de Inverno',
    'starts_at' => 'Ponferrada',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Ponferrada a Santiago pelo vale do Sil, por Las Médulas e pela Ribeira Sacra. Entra na Galiza por baixo e evita a serra do Cebreiro.',
    'best_season' => 'Primavera e outono',
    'position' => 11,
    'start' => $comum['start']($places, 'Ponferrada'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Las Médulas',
                'O Barco de Valdeorras',
                'A Rúa de Valdeorras',
                'Quiroga',
                'A Pobra do Brollón',
                'Monforte de Lemos',
                'Chantada',
                'Rodeiro',
                'Lalín',
                'Silleda',
                'Outeiro',
                'Santiago de Compostela',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'O Barco de Valdeorras',
                'Quiroga',
                'Chantada',
                'Silleda',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('belesar'),
                $comum['detour']('taboada'),
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'Para fugir à neve',
            'body' => 'Servia para evitar a neve do Cebreiro e as cheias do Valcarce, seguindo o vale do Sil. Usaram-no legiões romanas, almocreves e tropas napoleónicas.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/camino-invierno/informacion',
        ],
        [
            'title' => 'Oficial desde 2016',
            'body' => 'A Galiza reconheceu-o como Caminho oficial em 2016. Junta-se ao Sanabrês em A Laxe, no concelho de Lalín.',
            'source_label' => 'Vivecamino',
            'source_url' => 'https://vivecamino.com/camino-de-invierno/',
        ],
    ],

    'guide' => [
        'foot' => [
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -7.7127, 'lat' => 42.5936,
            'title' => 'Codos de Belesar',
            'body' => 'Descida empedrada e íngreme até ao Minho, com uma subida longa do outro lado. Com chuva, escorrega.',
            'source_url' => 'https://www.alberguescaminosantiago.com/camino-de-invierno/etapa-monforte-lemos-chantada/',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -7.7127465, 'lat' => 42.5936037, 'confirmed' => false,
            'title' => 'Desvio nos Codos de Belesar',
            'body' => 'A descida empedrada dos Codos não serve para bicicletas. Este plano desce ao Minho e sobe até Chantada pela estrada, com curvas apertadas.',
            'source_url' => 'https://www.gronze.com/etapa/monforte-lemos/chantada/al-loro',
        ],
        $comum['taboada'],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.5935714, 'lat' => 42.5437856,
            'title' => 'Castelo templário de Ponferrada',
            'body' => 'Do século XII. É aqui que este Caminho se separa do Francês.',
            'source_url' => 'https://www.gronze.com/camino-invierno/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.69282, 'lat' => 42.48765,
            'title' => 'Castelo de Cornatel',
            'body' => 'Fortaleza ligada aos Templários, em Priaranza.',
            'source_url' => 'https://www.gronze.com/camino-invierno/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Miradouro', 'lon' => -6.7682136, 'lat' => 42.4608403,
            'title' => 'Las Médulas',
            'body' => 'Paisagem moldada pelas minas romanas de ouro.',
            'source_url' => 'https://www.gronze.com/camino-invierno/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -7.2023, 'lat' => 42.3915,
            'title' => 'Túnel de Montefurado',
            'body' => 'Aberto pelos romanos para explorar o ouro do rio Sil.',
            'source_url' => 'https://www.santiagoturismo.com/files/2017/02/masallacamino.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -7.5147721, 'lat' => 42.5229602,
            'title' => 'Ponte medieval de Monforte de Lemos',
            'body' => 'Na capital da Ribeira Sacra.',
            'source_url' => 'https://www.gronze.com/camino-invierno/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Miradouro', 'lon' => -7.7253459, 'lat' => 42.5925703,
            'title' => 'Codos de Belesar',
            'body' => 'Descida empedrada ao canhão do Minho, entre vinhas em socalcos.',
            'source_url' => 'https://www.gronze.com/camino-invierno/informacion',
        ],
        ...$comum['highlights']['santiago'],
    ],
];
