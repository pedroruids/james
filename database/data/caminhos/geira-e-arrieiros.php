<?php

/*
 * Caminho da Geira e dos Arrieiros, de Braga a Santiago de Compostela, a pé (10 etapas) e de bicicleta (5).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Braga' => [-8.42745, 41.5498],
    'Caldelas' => [-8.37846, 41.66657],
    'Campo do Gerês' => [-8.19847, 41.75879],
    'Lobios' => [-8.09253, 41.87791],
    'Castro Laboreiro' => [-8.15934, 42.03053],
    'Cortegada' => [-8.16805, 42.20995],
    'Pazos de Arenteiro' => [-8.14559, 42.39854],
    'Beariz' => [-8.27073, 42.4662],
    'Codeseda' => [-8.43473, 42.61773],
    'Pontevea' => [-8.54611, 42.76211],
    'Santiago de Compostela' => [-8.54452, 42.87989],
];

return [
    'osm_relations' => [10868596],
    'name' => 'Caminho da Geira e dos Arrieiros',
    'starts_at' => 'Braga',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Braga a Santiago pela Geira romana, pelo Gerês, por Castro Laboreiro e pelas terras do vinho do Ribeiro. É um Caminho de serra, com paisagem forte e poucos serviços.',
    'best_season' => 'Primavera e outono',
    'position' => 13,
    'start' => $comum['start']($places, 'Braga'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Caldelas',
                'Campo do Gerês',
                'Lobios',
                'Castro Laboreiro',
                'Cortegada',
                'Pazos de Arenteiro',
                'Beariz',
                'Codeseda',
                'Pontevea',
                'Santiago de Compostela',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'Campo do Gerês',
                'Castro Laboreiro',
                'Pazos de Arenteiro',
                'Codeseda',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('geira'),
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'Da Geira aos almocreves',
            'body' => 'Parte da Sé de Braga pela Geira, a estrada romana para Astorga. Depois segue as rotas dos almocreves, os arrieiros, que levavam vinho do Ribeiro a Santiago.',
            'source_label' => 'Viaje Camino',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        [
            'title' => 'Aceite para a Compostela',
            'body' => 'A catedral de Santiago aceita-o para a Compostela desde 2019. Em dezembro de 2025 a Galiza anunciou uma categoria de itinerário cultural, que não o torna Caminho oficial.',
            'source_label' => 'Renascença',
            'source_url' => 'https://rr.pt/noticia/religiao/2025/12/26/caminho-de-santiago-governo-da-galiza-reconhece-caminho-da-geira-e-dos-arrieiros/453002/',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Prepara bem as noites',
                'body' => 'Há pouco alojamento. Reserva antes, leva comida e água e tem o traçado no telemóvel ou no GPS.',
                'source_label' => 'Viaje Camino',
                'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
            ],
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            [
                'title' => 'Só para quem está habituado',
                'body' => 'Dá para BTT, mas é exigente. Leva GPS, comida e água, e reserva a dormida antes.',
                'source_label' => 'Viaje Camino',
                'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
            ],
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'lon' => -8.1984725, 'lat' => 41.7587876,
            'title' => 'Serra com poucos serviços',
            'body' => 'Até Lobios atravessa-se o Parque Nacional da Peneda-Gerês. Leva água e comida, e vê a previsão.',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.3149, 'lat' => 41.6969,
            'title' => 'Trilho difícil',
            'body' => 'São cerca de 500 m com pedra. Desmonta se for preciso.',
            'source_url' => 'https://www.openstreetmap.org/relation/10868596',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.1488, 'lat' => 42.2568,
            'title' => 'Passadiço de madeira',
            'body' => 'São cerca de 240 m. Com chuva escorrega: leva a bicicleta à mão.',
            'source_url' => 'https://www.openstreetmap.org/relation/10868596',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.1401889, 'lat' => 41.7938072, 'confirmed' => false,
            'title' => 'Desvio na Portela do Homem',
            'body' => 'O trilho junto à fronteira tem pedra e degraus. Este plano segue pela estrada, a EM 308-1 e a OU-312.',
            'source_url' => 'https://www.openstreetmap.org/relation/10868596',
        ],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.4270042, 'lat' => 41.5500414,
            'title' => 'Sé de Braga',
            'body' => 'O ponto de partida, onde podes pedir a credencial.',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.1805, 'lat' => 41.77187,
            'title' => 'Miliários da Geira',
            'body' => 'Marcos da estrada romana de Braga a Astorga, no Parque Nacional da Peneda-Gerês.',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Miradouro', 'lon' => -8.1314433, 'lat' => 41.8086408,
            'title' => 'Portela do Homem',
            'body' => 'Passagem da fronteira para a Galiza.',
            'source_url' => 'https://rr.pt/noticia/religiao/2025/12/26/caminho-de-santiago-governo-da-galiza-reconhece-caminho-da-geira-e-dos-arrieiros/453002/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.1583759, 'lat' => 42.0227726,
            'title' => 'Castelo de Castro Laboreiro',
            'body' => 'Castelo medieval no alto da serra.',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.1731661, 'lat' => 42.2015189,
            'title' => 'Termas de Cortegada',
            'body' => 'Águas termais, junto ao Minho.',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.1452571, 'lat' => 42.3985457,
            'title' => 'Pazos de Arenteiro',
            'body' => 'Aldeia de moinhos e casas senhoriais, na terra do vinho do Ribeiro.',
            'source_url' => 'https://viajecaminodesantiago.com/pt/rotas-jacobeias/caminho-da-geira-e-dos-arrieiros/',
        ],
        ...$comum['highlights']['santiago'],
    ],
];
