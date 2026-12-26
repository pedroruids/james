<?php

/*
 * Caminho de Finisterra e Muxía, de Santiago de Compostela a Muxía, a pé (5 etapas) e de bicicleta (3).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Santiago de Compostela' => [-8.54575, 42.88049],
    'Negreira' => [-8.7428, 42.90406],
    'Olveiroa' => [-9.03966, 42.96685],
    'Corcubión' => [-9.19249, 42.94422],
    'Fisterra' => [-9.26299, 42.905],
    'Muxía' => [-9.21878, 43.10422],
];

return [
    'osm_relations' => [385098],
    // Finisterra fica num ramo marcado como "approach" e "alternative".
    'osm_roles' => ['approach', 'alternative'],
    'name' => 'Caminho de Finisterra e Muxía',
    'starts_at' => 'Santiago de Compostela',
    'ends_at' => 'Muxía',
    'summary' => 'De Santiago ao Atlântico: primeiro ao cabo Finisterra e depois, pela costa, a Muxía. É o único Caminho que começa em Santiago.',
    'best_season' => 'Maio a outubro',
    'position' => 8,
    'start' => $comum['start']($places, 'Santiago de Compostela'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Negreira',
                'Olveiroa',
                'Corcubión',
                'Fisterra',
                'Muxía',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'Olveiroa',
                'Fisterra',
                'Muxía',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'Até ao fim da terra',
            'body' => 'É o prolongamento até ao fim do mundo antigo. A Igreja ligou à história de Santiago um lugar que já atraía gente ao pôr do sol.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/santiago-finisterre/informacion',
        ],
        [
            'title' => 'Mais de 900 anos de peregrinos',
            'body' => 'Em 1119, o abade de Moraime já escrevia ao rei sobre o alojamento dos muitos peregrinos. O percurso foi recuperado nos anos 1990.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/santiago-finisterre/informacion',
        ],
        [
            'title' => 'A barca de pedra',
            'body' => 'Em Muxía, a lenda diz que a Virgem chegou numa barca de pedra para animar o apóstolo Tiago. As pedras junto ao santuário seriam o que resta dela.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/santiago-finisterre/informacion',
        ],
    ],

    'guide' => [
        'foot' => $comum['guide']['finisterra-foot'],
        'bike' => $comum['guide']['finisterra-bike'],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'lon' => -9.054, 'lat' => 42.964,
            'title' => 'O caminho divide-se',
            'body' => 'Depois de Olveiroa, em Hospital, um ramo vai para Finisterra e outro para Muxía. Este plano vai primeiro a Finisterra.',
            'source_url' => 'https://www.gronze.com/santiago-finisterre/informacion',
        ],

        // O que ver, por ordem de passagem.
        ...$comum['highlights']['santiago'],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.6951407, 'lat' => 42.9054195,
            'title' => 'Ponte Maceira',
            'body' => 'Ponte do século XIV sobre o Tambre, ligada a uma lenda sobre as relíquias de Santiago.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/37',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.73914, 'lat' => 42.90755,
            'title' => 'Pazo do Cotón',
            'body' => 'Fortaleza medieval de Negreira, restaurada no século XVII.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/37',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -9.126951, 'lat' => 42.9797961,
            'title' => 'Santuário das Neves',
            'body' => 'Do século XVIII, em Dumbría.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/37',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -9.1914361, 'lat' => 42.9442811,
            'title' => 'Igreja de San Marcos de Corcubión',
            'body' => 'Tem uma imagem policromada do século XV.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/37',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -9.2637195, 'lat' => 42.9017789,
            'title' => 'Santa María das Areas',
            'body' => 'Guarda o Santo Cristo de Fisterra, talha do século XIV.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/37',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -9.1997887, 'lat' => 43.0848845,
            'title' => 'Mosteiro de San Xiao de Moraime',
            'body' => 'Românico, com pinturas góticas dos pecados capitais.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/37',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -9.2196817, 'lat' => 43.1120121,
            'title' => 'Santuário da Virxe da Barca',
            'body' => 'Junto às pedras santas de Muxía. A lenda diz que a Virgem ali chegou numa barca de pedra.',
            'source_url' => 'https://www.gronze.com/santiago-finisterre/informacion',
        ],
    ],
];
