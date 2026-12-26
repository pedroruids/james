<?php

/*
 * Caminho Português desde Lisboa, de Lisboa a Santiago de Compostela, a pé (27 etapas) e de bicicleta (10).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Lisboa' => [-9.13262, 38.71009],
    'Póvoa de Santa Iria' => [-9.0637, 38.8594],
    'Vila Franca de Xira' => [-8.9871, 38.95359],
    'Azambuja' => [-8.86747, 39.06925],
    'Santarém' => [-8.68572, 39.23357],
    'Golegã' => [-8.48456, 39.40352],
    'Tomar' => [-8.41145, 39.60036],
    'Alvaiázere' => [-8.37942, 39.82361],
    'Alvorge' => [-8.45559, 39.9799],
    'Cernache' => [-8.4691, 40.13794],
    'Coimbra' => [-8.42939, 40.20763],
    'Sernadelo' => [-8.44843, 40.39345],
    'Águeda' => [-8.44864, 40.57568],
    'Albergaria-a-Velha' => [-8.47982, 40.69325],
    'São João da Madeira' => [-8.49216, 40.89917],
    'Grijó' => [-8.58156, 41.02807],
    'Porto (Sé)' => [-8.61111, 41.14308],
    'Vilarinho' => [-8.6819, 41.33857],
    'Barcelos' => [-8.61926, 41.53141],
    'Ponte de Lima' => [-8.58502, 41.76775],
    'Rubiães' => [-8.62443, 41.89647],
    'Tui' => [-8.64435, 42.04685],
    'O Porriño' => [-8.62145, 42.16275],
    'Redondela' => [-8.60815, 42.28316],
    'Pontevedra' => [-8.64422, 42.43101],
    'Caldas de Reis' => [-8.64318, 42.60399],
    'Padrón' => [-8.66134, 42.73903],
    'Santiago de Compostela' => [-8.54529, 42.88007],
    'Ansião' => [-8.43529, 39.91171],
];

return [
    'osm_relations' => [7684546, 12786090],
    'name' => 'Caminho Português desde Lisboa',
    'starts_at' => 'Lisboa',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Lisboa a Santiago por Santarém, Tomar, Coimbra e Porto. Começa junto ao Tejo e, a partir do Porto, segue o Caminho Central.',
    'best_season' => 'Primavera e outono',
    'position' => 7,
    'start' => $comum['start']($places, 'Lisboa'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Póvoa de Santa Iria',
                'Vila Franca de Xira',
                'Azambuja',
                'Santarém',
                'Golegã',
                'Tomar',
                'Alvaiázere',
                'Alvorge',
                'Cernache',
                'Coimbra',
                'Sernadelo',
                'Águeda',
                'Albergaria-a-Velha',
                'São João da Madeira',
                'Grijó',
                'Porto (Sé)',
                'Vilarinho',
                'Barcelos',
                'Ponte de Lima',
                'Rubiães',
                'Tui',
                'O Porriño',
                'Redondela',
                'Pontevedra',
                'Caldas de Reis',
                'Padrón',
                'Santiago de Compostela',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'Santarém',
                'Tomar',
                'Ansião',
                'Coimbra',
                'Albergaria-a-Velha',
                'Porto (Sé)',
                'Barcelos',
                'Tui',
                'Pontevedra',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('labruja'),
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'Pela estrada romana',
            'body' => 'Portugal ganhou peso nas peregrinações no século XII, com a independência. O Caminho aproveitou estradas romanas, como a via XVI, que ligava Lisboa a Braga.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/articulos/historia-camino-portugues-15259',
        ],
        [
            'title' => 'A rainha peregrina',
            'body' => 'A rainha Santa Isabel foi a Santiago em 1325. Está sepultada em Coimbra, em Santa Clara-a-Nova, à beira do Caminho.',
            'source_label' => 'Turismo do Centro',
            'source_url' => 'https://turismodocentro.pt/wp-content/uploads/2023/09/Guia-Caminhos-de-Santiago-Centro-de-Portugal_Site-TCP.pdf',
        ],
        [
            'title' => 'Troços certificados',
            'body' => 'O traçado português está certificado por regiões. O da Região Centro, com 191,6 km, desde julho de 2023, e o do Porto e Norte desde dezembro do mesmo ano.',
            'source_label' => 'Turismo de Portugal',
            'source_url' => 'https://business.turismodeportugal.pt/pt/Conhecer/programas-iniciativas/caminhos-da-fe/Paginas/certificado-caminho-portugues-santiago-central-regiao-centro.aspx',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Calor e poucas fontes',
                'body' => 'No verão faz muito calor no Ribatejo e há poucas fontes. Vai na primavera ou no outono e sai cedo.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-portugues/informacion',
            ],
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            [
                'title' => 'Bom para bicicleta',
                'body' => 'É um dos Caminhos mais fáceis de bicicleta. O mais difícil é o trânsito em alguns troços de estrada e a saída de Tomar.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-portugues/informacion',
            ],
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -9.0637, 'lat' => 38.8594,
            'title' => 'Dormir nos primeiros dias',
            'body' => 'O albergue de Alpriate aparece como fechado no OpenStreetMap. Se não encontrares dormida na Póvoa, o comboio volta a Lisboa e podes continuar daqui no dia seguinte.',
            'source_url' => 'https://www.openstreetmap.org/relation/7684546',
        ],
        [
            'kind' => 'alert', 'lon' => -8.9532, 'lat' => 39.006,
            'title' => 'Bermas com trânsito',
            'body' => 'No Ribatejo há troços pela berma da estrada. Vai com colete e, a pé, de frente para os carros.',
            'source_url' => 'https://www.gronze.com/camino-portugues/informacion',
        ],
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -8.6021, 'lat' => 41.847,
            'title' => 'Subida da Labruja',
            'body' => 'É a subida mais dura da parte portuguesa: 315 m em 4,2 km, por piso de pedra. Leva água, porque não há serviços até Rubiães.',
            'source_url' => 'https://santiagoways.com/pt/etapa-de-ponte-da-lima-a-rubiaes/',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.6124, 'lat' => 41.1424,
            'title' => 'Escadas à saída da Sé do Porto',
            'body' => 'O traçado desce as Escadas do Colégio. Desce à mão ou contorna pelas ruas até à Ribeira.',
            'source_url' => 'https://www.openstreetmap.org/relation/12786090',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.6451, 'lat' => 42.033,
            'title' => 'Escadas na Fortaleza de Valença',
            'body' => 'Há escadas à saída da fortaleza e outras curtas no centro de Tui. Desmonta nesses pontos.',
            'source_url' => 'https://www.openstreetmap.org/relation/12786090',
        ],
        [
            'kind' => 'alert', 'lon' => -8.6443543, 'lat' => 42.0468523,
            'title' => 'Muda a hora em Espanha',
            'body' => 'Em Tui é mais uma hora do que em Portugal. Conta com isso para o check-in e para as lojas.',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.6017175, 'lat' => 41.8468295, 'confirmed' => false,
            'title' => 'Desvio por estrada na Labruja',
            'body' => 'O traçado a pé tem degraus de rocha, onde é preciso levar a bicicleta às costas. Este plano segue pela M-522 e pela N-201 até Rubiães. A N-201 tem trânsito: vai pela berma e com luzes.',
            'source_url' => 'https://santiagoways.com/pt/etapa-de-ponte-da-lima-a-rubiaes/',
        ],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -9.1326337, 'lat' => 38.7095068,
            'title' => 'Sé de Lisboa',
            'body' => 'Do século XII. O Caminho sai daqui para norte, junto ao Tejo.',
            'source_url' => 'https://www.gronze.com/camino-portugues/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.419, 'lat' => 39.6036,
            'title' => 'Convento de Cristo',
            'body' => 'Em Tomar, com uma charola do século XII. Património Mundial desde 1983.',
            'source_url' => 'https://turismodocentro.pt/wp-content/uploads/2023/09/Guia-Caminhos-de-Santiago-Centro-de-Portugal_Site-TCP.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.43763, 'lat' => 40.20289,
            'title' => 'Santa Clara-a-Nova',
            'body' => 'Em Coimbra. Guarda o túmulo da Rainha Santa Isabel, que peregrinou a Santiago em 1325.',
            'source_url' => 'https://turismodocentro.pt/wp-content/uploads/2023/09/Guia-Caminhos-de-Santiago-Centro-de-Portugal_Site-TCP.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.4269447, 'lat' => 40.2087817,
            'title' => 'Sé Velha de Coimbra',
            'body' => 'A catedral românica da cidade.',
            'source_url' => 'https://turismodocentro.pt/wp-content/uploads/2023/09/Guia-Caminhos-de-Santiago-Centro-de-Portugal_Site-TCP.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.487112, 'lat' => 40.696605,
            'title' => 'Albergaria-a-Velha',
            'body' => 'D. Teresa terá fundado aqui uma albergaria de peregrinos em 1117.',
            'source_url' => 'https://turismodocentro.pt/wp-content/uploads/2023/09/Guia-Caminhos-de-Santiago-Centro-de-Portugal_Site-TCP.pdf',
        ],
        ...$comum['highlights']['central'],
        ...$comum['highlights']['santiago'],
    ],
];
