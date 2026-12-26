<?php

/*
 * Caminho Inglês, de Ferrol a Santiago de Compostela, a pé (5 etapas) e de bicicleta (2).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Ferrol' => [-8.24371, 43.47849],
    'Pontedeume' => [-8.17188, 43.40726],
    'Betanzos' => [-8.21055, 43.27948],
    'Hospital de Bruma' => [-8.36417, 43.15125],
    'Sigüeiro' => [-8.44175, 42.96879],
    'Santiago de Compostela' => [-8.54472, 42.88106],
];

return [
    'osm_relations' => [1102966],
    'name' => 'Caminho Inglês',
    'starts_at' => 'Ferrol',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Ferrol a Santiago por Pontedeume e Betanzos, em cinco dias a pé. Era o Caminho de quem chegava por mar do norte da Europa.',
    'best_season' => 'Maio a outubro',
    'position' => 4,
    'start' => $comum['start']($places, 'Ferrol'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Pontedeume',
                'Betanzos',
                'Hospital de Bruma',
                'Sigüeiro',
                'Santiago de Compostela',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'Betanzos',
                'Santiago de Compostela',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'Peregrinos que vinham de barco',
            'body' => 'Era o Caminho de quem vinha por mar das ilhas Britânicas, da Flandres e da Escandinávia. O marco inicial é 1147, quando uma frota de cruzados visitou o túmulo.',
            'source_label' => 'Área Santiago',
            'source_url' => 'https://www.santiagoturismo.com/files/2017/02/alendocamino.pdf',
        ],
        [
            'title' => 'Auge e queda',
            'body' => 'Em 1456, o inglês William Wey contou cerca de 84 navios na baía da Corunha. A Reforma, a proibição das peregrinações por Henrique VIII e a guerra entre Inglaterra e Espanha quase acabaram com este Caminho. Renasceu nos anos 1990.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/camino-ingles/informacion',
        ],
        [
            'title' => 'Dois portos, dois ramos',
            'body' => 'Há um ramo de Ferrol e outro da Corunha, que se juntam perto de Bruma. O da Corunha tem cerca de 73 km e só dá Compostela com condições. Este plano é o de Ferrol.',
            'source_label' => 'Camino Inglés',
            'source_url' => 'https://www.caminoingles.gal/en/historia-e-informacion-do-camino-ingles',
        ],
    ],

    'guide' => [
        'foot' => [
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            ...$comum['guide']['ingles-bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.243712, 'lat' => 43.4784904,
            'title' => 'Não chega para a Compostela',
            'body' => 'De bicicleta são precisos 200 km e este Caminho tem cerca de 113. Podes fazê-lo na mesma e carimbar a credencial.',
            'source_url' => 'https://www.gronze.com/camino-ingles/informacion',
        ],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.17409, 'lat' => 43.49811,
            'title' => 'Mosteiro de San Martiño de Xubia',
            'body' => 'Do século VIII, refeito no XII, em Narón.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/16',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.1694452, 'lat' => 43.4093852,
            'title' => 'Ponte de Pontedeume',
            'body' => 'Sobre o Eume. Do século XIV, refeita entre 1863 e 1870.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/16',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.172042, 'lat' => 43.4076949,
            'title' => 'Torreão dos Andrade',
            'body' => 'No centro da vila medieval de Pontedeume.',
            'source_url' => 'https://caminoingles.gal/folletos/slow/es/GEN02-FERROL-SANTIAGO%20%5BES%5D.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.2113884, 'lat' => 43.2823451,
            'title' => 'Igreja de San Francisco de Betanzos',
            'body' => 'Gótica, do século XIV.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/16',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.2114997, 'lat' => 43.2808579,
            'title' => 'Igreja de Santiago de Betanzos',
            'body' => 'Do século XV.',
            'source_url' => 'https://turismo.dacoruna.gal/en/node/16',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.363444, 'lat' => 43.1503899,
            'title' => 'Capela de San Lourenzo de Bruma',
            'body' => 'É o que resta de um hospital de peregrinos.',
            'source_url' => 'https://artsandculture.google.com/story/rQWB6mGXM5HdLw',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.4456349, 'lat' => 42.9658086,
            'title' => 'Ponte de Sigüeiro',
            'body' => 'Medieval, sobre o Tambre. Está ligada a Fernán Pérez de Andrade.',
            'source_url' => 'https://www.santiagoturismo.com/files/2017/02/alendocamino.pdf',
        ],
        ...$comum['highlights']['santiago'],
    ],
];
