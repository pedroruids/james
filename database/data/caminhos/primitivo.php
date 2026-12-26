<?php

/*
 * Caminho Primitivo, de Oviedo a Santiago de Compostela, a pé (14 etapas) e de bicicleta (7).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Oviedo' => [-5.84369, 43.36227],
    'Grado' => [-6.07346, 43.38799],
    'Salas' => [-6.26325, 43.41021],
    'Tineo' => [-6.41507, 43.33788],
    'Pola de Allande' => [-6.62074, 43.27423],
    'Berducedo' => [-6.76723, 43.2331],
    'Grandas de Salime' => [-6.87548, 43.21752],
    'A Fonsagrada' => [-7.06766, 43.12483],
    'O Cádavo' => [-7.24527, 43.01519],
    'Lugo' => [-7.55599, 43.01013],
    'A Ponte Ferreira' => [-7.81667, 42.9467],
    'Melide' => [-8.01469, 42.91396],
    'Arzúa' => [-8.16493, 42.92634],
    'O Pedrouzo' => [-8.36242, 42.90468],
    'Santiago de Compostela' => [-8.54472, 42.88106],
];

return [
    'osm_relations' => [2163938, 19586861, 19586860, 19586862, 19586859, 19586857, 19586856, 19586855, 19586854, 19586853, 10526092, 2163559],
    'name' => 'Caminho Primitivo',
    'starts_at' => 'Oviedo',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Oviedo a Santiago pelas montanhas das Astúrias e por Lugo. É tido como o primeiro Caminho. É mais curto do que o Francês, mas bastante mais duro.',
    'best_season' => 'Junho a setembro',
    'position' => 5,
    'start' => $comum['start']($places, 'Oviedo'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Grado',
                'Salas',
                'Tineo',
                'Pola de Allande',
                'Berducedo',
                'Grandas de Salime',
                'A Fonsagrada',
                'O Cádavo',
                'Lugo',
                'A Ponte Ferreira',
                'Melide',
                'Arzúa',
                'O Pedrouzo',
                'Santiago de Compostela',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $comum['stages']($places, [
                'Salas',
                'Pola de Allande',
                'Grandas de Salime',
                'A Fonsagrada',
                'Lugo',
                'Melide',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('tineo'),
                $comum['detour']('puerto-del-palo'),
                $comum['detour']('grandas'),
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'O primeiro Caminho',
            'body' => 'É tido como o primeiro porque liga Oviedo, a corte de Afonso II, ao túmulo recém-achado. Foi muito usado nos séculos IX e X e aproveita estradas romanas do interior.',
            'source_label' => 'ICOMOS',
            'source_url' => 'https://whc.unesco.org/document/153998',
        ],
        [
            'title' => 'Afonso II, o primeiro peregrino',
            'body' => 'Por volta de 820, o bispo Teodomiro terá identificado o túmulo do apóstolo. O rei Afonso II aceitou a descoberta e mandou fazer ali uma igreja. A tradição faz dele o primeiro peregrino, vindo de Oviedo.',
            'source_label' => 'Museo das Peregrinacións',
            'source_url' => 'https://museoperegrinacions.xunta.gal/sites/default/files/inline-files/portugues.pdf',
        ],
        [
            'title' => 'As relíquias de Oviedo',
            'body' => 'A Câmara Santa, na catedral, guardava relíquias que faziam de Oviedo um destino por si só. O Caminho entrou no Património Mundial em 2015 e junta-se ao Francês em Melide.',
            'source_label' => 'ICOMOS',
            'source_url' => 'https://whc.unesco.org/document/153998',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Montanha a sério',
                'body' => 'Os primeiros dias têm subidas longas e pouca gente. Leva roupa para frio e chuva, mesmo no verão, e vê a previsão antes de passares a serra.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-primitivo/informacion',
            ],
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            [
                'title' => 'Chuva e lama',
                'body' => 'Depois de chover, os trilhos entre Salas e Pola de Allande ficam com muita lama. Nesses dias, vai pela estrada.',
                'source_label' => 'Viaje Camino',
                'source_url' => 'https://viajecaminodesantiago.com/camino-primitivo-en-bicicleta-oviedo-santiago/',
            ],
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -6.6207436, 'lat' => 43.2742277,
            'title' => 'Serra sem serviços',
            'body' => 'No troço alto não há serviços durante cerca de 25 km, se fores pela variante de Hospitales, e pode haver nevoeiro ou neve. Com mau tempo, não vás pelos Hospitales. Este plano passa por Pola de Allande.',
            'source_url' => 'https://www.gronze.com/camino-primitivo/informacion',
        ],
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -7.5559855, 'lat' => 43.0101328,
            'title' => '30 km quase sem serviços',
            'body' => 'Entre San Román da Retorta e Melide são cerca de 30 km sem bares. Leva comida e reserva a dormida.',
            'source_url' => 'https://www.gronze.com/camino-primitivo/informacion',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -7.5573, 'lat' => 43.0098,
            'title' => 'Escadas à saída de Lugo',
            'body' => 'São cerca de 30 m com degraus. Desmonta nesse ponto.',
            'source_url' => 'https://www.openstreetmap.org/relation/19586853',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.3678897, 'lat' => 43.370671, 'confirmed' => false,
            'title' => 'Desvio antes de Tineo',
            'body' => 'O trilho tem pedra e lama. Este plano segue pela AS-216 até Tineo.',
            'source_url' => 'https://viajecaminodesantiago.com/camino-primitivo-en-bicicleta-oviedo-santiago/',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.6111588, 'lat' => 43.2718695, 'confirmed' => false,
            'title' => 'Desvio no Puerto del Palo',
            'body' => 'A descida do Puerto del Palo é de pedra solta e muito inclinada. Este plano vai pela AS-14, de Pola de Allande a Berducedo.',
            'source_url' => 'https://viajecaminodesantiago.com/camino-primitivo-en-bicicleta-oviedo-santiago/',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.9080859, 'lat' => 43.211347, 'confirmed' => false,
            'title' => 'Desvio à saída de Grandas de Salime',
            'body' => 'Um troço do traçado é proibido a bicicletas. Este plano segue pela AS-12.',
            'source_url' => 'https://www.openstreetmap.org/relation/19586859',
        ],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -5.8434013, 'lat' => 43.3624558,
            'title' => 'Câmara Santa de Oviedo',
            'body' => 'Na catedral. As relíquias que guarda atraíam os peregrinos. É Património Mundial.',
            'source_url' => 'https://www.spain.info/es/camino-santiago/camino-primitivo-santiago/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.15651, 'lat' => 43.40923,
            'title' => 'Mosteiro de Cornellana',
            'body' => 'Fundado em 1024.',
            'source_url' => 'https://www.escapadarural.com/blog/que-ver-en-el-camino-primitivo-de-santiago/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.2606446, 'lat' => 43.4087606,
            'title' => 'Torre e colegiada de Salas',
            'body' => 'A torre é do século XIV.',
            'source_url' => 'https://www.escapadarural.com/blog/que-ver-en-el-camino-primitivo-de-santiago/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Museu', 'lon' => -6.4148552, 'lat' => 43.3354162,
            'title' => 'Museu de Arte Sacra de Tineo',
            'body' => 'Talhas dos séculos XII a XV, com um Santiago peregrino.',
            'source_url' => 'https://www.escapadarural.com/blog/que-ver-en-el-camino-primitivo-de-santiago/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.4795321, 'lat' => 43.3399409,
            'title' => 'Mosteiro de Obona',
            'body' => 'O rei Afonso IX fez dele passagem do Caminho.',
            'source_url' => 'https://www.escapadarural.com/blog/que-ver-en-el-camino-primitivo-de-santiago/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.6954172, 'lat' => 43.2658536,
            'title' => 'Aldeia de Montefurado',
            'body' => 'O nome vem das galerias romanas de ouro.',
            'source_url' => 'https://www.escapadarural.com/blog/que-ver-en-el-camino-primitivo-de-santiago/',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -7.557672, 'lat' => 43.0112948,
            'title' => 'Muralha romana de Lugo',
            'body' => 'Conserva o perímetro inteiro, com mais de 2 km e 85 torres.',
            'source_url' => 'https://www.spain.info/es/camino-santiago/camino-primitivo-santiago/',
        ],
        ...$comum['highlights']['santiago'],
    ],
];
