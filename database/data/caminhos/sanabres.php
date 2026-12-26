<?php

/*
 * Caminho Sanabrês, de Granja de Moreruela a Santiago de Compostela, a pé (14 etapas) e de bicicleta (6).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Granja de Moreruela' => [-5.74093, 41.80973],
    'Tábara' => [-5.9577, 41.82772],
    'Santa Marta de Tera' => [-5.97069, 41.99493],
    'Mombuey' => [-6.32996, 42.02326],
    'Puebla de Sanabria' => [-6.63291, 42.0553],
    'Lubián' => [-6.90543, 42.03517],
    'A Gudiña' => [-7.14035, 42.06055],
    'Laza' => [-7.46207, 42.06095],
    'Xunqueira de Ambía' => [-7.73516, 42.20506],
    'Ourense' => [-7.86412, 42.33665],
    'Cea' => [-7.98662, 42.47356],
    'O Castro (Dozón)' => [-8.04659, 42.57219],
    'Silleda' => [-8.24668, 42.69602],
    'Outeiro' => [-8.41716, 42.7684],
    'Santiago de Compostela' => [-8.54452, 42.87989],
];

return [
    'osm_relations' => [2164353, 2164354],
    'name' => 'Caminho Sanabrês',
    'starts_at' => 'Granja de Moreruela',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Granja de Moreruela a Santiago por Puebla de Sanabria e Ourense. É o ramo da Via da Prata que entra na Galiza pelas serras, com aldeias pequenas, portelas altas e muita calma.',
    'best_season' => 'Maio, junho e setembro',
    'position' => 10,
    'start' => $comum['start']($places, 'Granja de Moreruela'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Tábara',
                'Santa Marta de Tera',
                'Mombuey',
                'Puebla de Sanabria',
                'Lubián',
                'A Gudiña',
                'Laza',
                'Xunqueira de Ambía',
                'Ourense',
                'Cea',
                'O Castro (Dozón)',
                'Silleda',
                'Outeiro',
                'Santiago de Compostela',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'Santa Marta de Tera',
                'Puebla de Sanabria',
                'A Gudiña',
                'Xunqueira de Ambía',
                'O Castro (Dozón)',
                'Santiago de Compostela',
            ]),
            'detours' => [
                ...$comum['sanabres']['detours'],
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'O ramo da Via da Prata',
            'body' => 'Quem vem de Sevilha pode seguir para Astorga ou virar aqui para oeste, por Ourense. São cerca de 370 km até Santiago.',
            'source_label' => 'Junta de Castela e Leão',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        [
            'title' => 'Terra de hospitais e de livros',
            'body' => 'Em Rionegro del Puente nasceu a confraria dos Falifos, que construiu 29 hospitais. De um mosteiro de Tábara saíram três manuscritos iluminados do Beato.',
            'source_label' => 'Turismo de Zamora',
            'source_url' => 'https://www.turismoenzamora.es/wp-content/uploads/2022/09/camino-Sanabres-2022.pdf',
        ],
        [
            'title' => 'O Santiago peregrino de Santa Marta',
            'body' => 'A igreja de Santa Marta de Tera, do início do século XII, tem na porta sul uma célebre estátua de Santiago.',
            'source_label' => 'Turismo de Zamora',
            'source_url' => 'https://www.turismoenzamora.es/wp-content/uploads/2022/09/camino-Sanabres-2022.pdf',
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
        ...$comum['sanabres']['alerts'],

        // O que ver, por ordem de passagem.
        ...$comum['highlights']['sanabres'],
        ...$comum['highlights']['ourense'],
        ...$comum['highlights']['santiago'],
    ],
];
