<?php

/*
 * Caminho Português da Costa, de Porto a Santiago de Compostela, a pé (13 etapas) e de bicicleta (5).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Porto (Sé)' => [-8.61111, 41.14308],
    'Labruge' => [-8.7152, 41.27794],
    'Póvoa de Varzim' => [-8.76465, 41.37938],
    'Marinhas' => [-8.78266, 41.55915],
    'Viana do Castelo' => [-8.83311, 41.69333],
    'Caminha' => [-8.83884, 41.87576],
    'Porto Mougás' => [-8.87386, 42.05057],
    'A Ramallosa' => [-8.81824, 42.11004],
    'Vigo' => [-8.71028, 42.22863],
    'Redondela' => [-8.60815, 42.28316],
    'Pontevedra' => [-8.64422, 42.43101],
    'Caldas de Reis' => [-8.64318, 42.60399],
    'Padrón' => [-8.66134, 42.73903],
    'Santiago de Compostela' => [-8.54529, 42.88007],
    'Vila Praia de Âncora' => [-8.85344, 41.81012],
    'Baiona' => [-8.85019, 42.11825],
];

return [
    'osm_relations' => [6100606, 18168169, 12786089, 12786090],
    'name' => 'Caminho Português da Costa',
    'starts_at' => 'Porto',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'Do Porto a Santiago junto ao mar, por Viana do Castelo, Caminha, Baiona e Vigo. É plano em boa parte, passa muitas praias e junta-se ao Central em Redondela.',
    'best_season' => 'Maio a setembro',
    'position' => 2,
    'start' => $comum['start']($places, 'Porto (Sé)'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Labruge',
                'Póvoa de Varzim',
                'Marinhas',
                'Viana do Castelo',
                'Caminha',
                'Porto Mougás',
                'A Ramallosa',
                'Vigo',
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
                'Póvoa de Varzim',
                'Vila Praia de Âncora',
                'Baiona',
                'Pontevedra',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('costa-mtb'),
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'O Caminho do litoral',
            'body' => 'Servia sobretudo as populações do litoral e quem chegava por mar. Há uso local desde o século XII, mas só ganhou importância a partir do século XV.',
            'source_label' => 'Visit Porto',
            'source_url' => 'https://visitporto.travel/storage/01HRWDCK4YFGHYGTX62AX2WBFT.pdf',
        ],
        [
            'title' => 'De esquecido a favorito',
            'body' => 'Foi estudado e marcado a partir de 1993 e reconhecido pela Galiza em 2010. Em Portugal está certificado desde fevereiro de 2022.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/camino-portugues-costa/informacion',
        ],
        [
            'title' => 'O que mais cresce',
            'body' => 'Em 2026, até 4 de dezembro, deu mais de 111 mil Compostelas.',
            'source_label' => 'InfoVaticana',
            'source_url' => 'https://infovaticana.com/2026/12/09/camino-santiago-record-peregrinos-2026-ano-santo-xacobeo/',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'A travessia do Minho',
                'body' => 'Já não há ferry público entre Caminha e A Guarda. Passa-se em táxis de barco licenciados, por 6 a 10 €, com menos horários no inverno. Combina na véspera.',
                'source_label' => 'Way to Santiago Guide',
                'source_url' => 'https://waytosantiagoguide.com/en/caminha/ferry-and-logistics/',
            ],
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            [
                'title' => 'A travessia do Minho',
                'body' => 'Já não há ferry público entre Caminha e A Guarda. Passa-se em táxis de barco licenciados, com menos horários no inverno. Pergunta antes se levam a bicicleta. Em alternativa, vai por Valença e Tui.',
                'source_label' => 'Way to Santiago Guide',
                'source_url' => 'https://waytosantiagoguide.com/en/caminha/ferry-and-logistics/',
            ],
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'lon' => -8.8388375, 'lat' => 41.8757598,
            'title' => 'Barco em Caminha',
            'body' => 'A travessia do Minho faz-se em táxis de barco licenciados. Reserva na véspera, sobretudo no inverno e com vento.',
            'source_url' => 'https://waytosantiagoguide.com/en/caminha/ferry-and-logistics/',
        ],
        [
            'kind' => 'alert', 'lon' => -8.874, 'lat' => 41.9,
            'title' => 'Muda a hora em Espanha',
            'body' => 'Do outro lado do Minho é mais uma hora do que em Portugal. Conta com isso para o barco e para o check-in.',
        ],
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -8.7786, 'lat' => 41.3979,
            'title' => 'Passadiços junto à praia',
            'body' => 'Há vários troços em madeira, que escorregam com chuva. Com vento forte leva um corta-vento.',
            'source_url' => 'https://www.openstreetmap.org/relation/6100606',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.8475, 'lat' => 41.7765,
            'title' => 'Escadas antes de Vila Praia de Âncora',
            'body' => 'São cerca de 26 m com degraus. Desmonta nesse ponto.',
            'source_url' => 'https://www.openstreetmap.org/relation/6100606',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.7676798, 'lat' => 41.3801364, 'confirmed' => false,
            'title' => 'Percurso de BTT até às Marinhas',
            'body' => 'Os passadiços da praia não são para bicicletas. Este plano segue o percurso de BTT da Costa, entre a Póvoa de Varzim e as Marinhas.',
            'source_url' => 'https://www.openstreetmap.org/relation/16409360',
        ],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.61131, 'lat' => 41.1428,
            'title' => 'Sé do Porto',
            'body' => 'Românica, reconstruída no século XII pelo bispo D. Hugo, com claustro gótico de 1385. É o ponto de partida.',
            'source_url' => 'https://www.infopedia.pt/artigos/$se-catedral-do-porto',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.739118, 'lat' => 41.3530043,
            'title' => 'Mosteiro de Santa Clara',
            'body' => 'Em Vila do Conde, começado em 1319. O aqueduto de 999 arcos é de 1705 a 1714.',
            'source_url' => 'https://www.infopedia.pt/artigos/$mosteiro-de-santa-clara-(vila-do-conde)',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.78833, 'lat' => 41.62533,
            'title' => 'Igreja de Santiago de Castelo do Neiva',
            'body' => 'Consagrada a Santiago em 862, poucas décadas depois do achado do túmulo.',
            'source_url' => 'https://www.altominho.com.pt/wp-content/uploads/2022/07/ssam1596m.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Museu', 'lon' => -8.8282202, 'lat' => 41.6923842,
            'title' => 'Hospital Velho de Viana',
            'body' => 'Hospedaria de peregrinos de 1468, hoje centro interpretativo do Caminho.',
            'source_url' => 'https://www.altominho.com.pt/wp-content/uploads/2022/07/ssam1596m.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Museu', 'lon' => -8.8301131, 'lat' => 41.690216,
            'title' => 'Navio Gil Eannes',
            'body' => 'Navio-hospital da frota do bacalhau, de 1955.',
            'source_url' => 'https://porto-north-portugal.com/br/viana-do-castelo-portugal-br.html',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.838498, 'lat' => 41.8780847,
            'title' => 'Igreja Matriz de Caminha',
            'body' => 'Primeira pedra em 1488, inaugurada em 1556, com um teto de madeira de 1565.',
            'source_url' => 'https://www.infopedia.pt/artigos/$igreja-matriz-de-caminha',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.8710104, 'lat' => 41.8905131,
            'title' => 'Castro de Santa Trega',
            'body' => 'Povoado fortificado do século IV a.C., sobre a foz do Minho.',
            'source_url' => 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.8761177, 'lat' => 42.0029723,
            'title' => 'Mosteiro de Oia',
            'body' => 'Fundado em 1137 à beira-mar. Ajudou a defender a costa.',
            'source_url' => 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.8504, 'lat' => 42.124,
            'title' => 'Fortaleza de Monterreal',
            'body' => 'Sobre a baía de Baiona. Hoje é um parador.',
            'source_url' => 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.8126091, 'lat' => 42.1154513,
            'title' => 'Ponte da Ramallosa',
            'body' => 'Ponte românica entre Baiona e Nigrán.',
            'source_url' => 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1',
        ],
        ...$comum['highlights']['central-galiza'],
        ...$comum['highlights']['santiago'],
    ],
];
