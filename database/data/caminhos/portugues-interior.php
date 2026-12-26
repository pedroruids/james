<?php

/*
 * Caminho Português do Interior, de Viseu a Santiago de Compostela, a pé (19 etapas) e de bicicleta (9).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Viseu' => [-7.91174, 40.65987],
    'Almargem' => [-7.89427, 40.7633],
    'Ribolhos' => [-7.92964, 40.88225],
    'Bigorne' => [-7.88551, 41.00868],
    'Lamego' => [-7.80899, 41.09774],
    'Santa Marta de Penaguião' => [-7.78343, 41.20964],
    'Vila Real' => [-7.7432, 41.3001],
    'Vila Pouca de Aguiar' => [-7.64326, 41.50024],
    'Vidago' => [-7.57185, 41.63951],
    'Chaves' => [-7.46919, 41.7395],
    'Verín' => [-7.43784, 41.94018],
    'Viladerrei' => [-7.59572, 42.01441],
    'Xinzo de Limia' => [-7.72551, 42.06289],
    'Allariz' => [-7.80175, 42.19019],
    'Ourense' => [-7.86412, 42.33665],
    'Cea' => [-7.98662, 42.47356],
    'O Castro (Dozón)' => [-8.04659, 42.57219],
    'Silleda' => [-8.24668, 42.69602],
    'Outeiro' => [-8.41716, 42.7684],
    'Santiago de Compostela' => [-8.54452, 42.87989],
];

return [
    'osm_relations' => [7542697, 7542876, 2164354],
    'name' => 'Caminho Português do Interior',
    'starts_at' => 'Viseu',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Viseu a Santiago por Lamego, Régua, Vila Real e Chaves. Atravessa o Douro vinhateiro e entra na Galiza por Verín, onde se junta ao Sanabrês.',
    'best_season' => 'Primavera e outono',
    'position' => 12,
    'start' => $comum['start']($places, 'Viseu'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Almargem',
                'Ribolhos',
                'Bigorne',
                'Lamego',
                'Santa Marta de Penaguião',
                'Vila Real',
                'Vila Pouca de Aguiar',
                'Vidago',
                'Chaves',
                'Verín',
                'Viladerrei',
                'Xinzo de Limia',
                'Allariz',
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
                'Ribolhos',
                'Lamego',
                'Vila Real',
                'Vidago',
                'Verín',
                'Allariz',
                'Cea',
                'Silleda',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('lamego'),
                $comum['detour']('taboada'),
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'Albergarias de uma rainha',
            'body' => 'É uma rota medieval documentada cedo. Antes de 1160, a rainha D. Mafalda fundou albergarias em Penajóia e em Chaves.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
        ],
        [
            'title' => 'Recuperado e certificado',
            'body' => 'A recuperação começou em 2007 e ficou completa em 2012. Está certificado desde outubro de 2021: são 214 km em Portugal, por oito municípios, com 24 igrejas ou capelas dedicadas a São Tiago.',
            'source_label' => 'Governo de Portugal',
            'source_url' => 'https://portugal.gov.pt/gc22/comunicacao/noticias/certificado-caminho-portugues-de-santiago-interior',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Poucos peregrinos',
                'body' => 'É um Caminho tranquilo. Telefona aos albergues na véspera para saberes se estão abertos e quem tem a chave.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
            ],
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            [
                'title' => 'Exigente de bicicleta',
                'body' => 'A Gronze não recomenda este Caminho de bicicleta: tem rampas com mais de 20% e a alternativa por estrada, a N2, tem trânsito perigoso. Vai só se tiveres experiência de BTT.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
            ],
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -7.7878, 'lat' => 41.165,
            'title' => 'Rampas à saída da Régua',
            'body' => 'A subida tem rampas com mais de 20%. Conta com troços a empurrar.',
            'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -7.7821, 'lat' => 41.1535,
            'title' => 'Passadiço de madeira',
            'body' => 'São cerca de 300 m junto ao rio. Vai devagar e dá prioridade a quem anda a pé.',
            'source_url' => 'https://www.openstreetmap.org/relation/7542697',
        ],
        [
            'kind' => 'alert', 'lon' => -7.4691917, 'lat' => 41.7394953,
            'title' => 'Muda a hora em Espanha',
            'body' => 'Ao passares a fronteira é mais uma hora do que em Portugal. Conta com isso para o check-in e para as lojas.',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -7.817553, 'lat' => 41.0904097, 'confirmed' => false,
            'title' => 'Desvio no escadório dos Remédios',
            'body' => 'O traçado desce o escadório do santuário. Este plano desce pela estrada até ao centro de Lamego.',
            'source_url' => 'https://www.openstreetmap.org/relation/7542697',
        ],
        $comum['taboada'],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -7.910744, 'lat' => 40.6597877,
            'title' => 'Sé de Viseu',
            'body' => 'Com origem no século XII. É o ponto de partida.',
            'source_url' => 'https://turismodocentro.pt/wp-content/uploads/2023/09/Guia-Caminhos-de-Santiago-Centro-de-Portugal_Site-TCP.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -7.8166328, 'lat' => 41.0916731,
            'title' => 'Santuário dos Remédios',
            'body' => 'Em Lamego. O bispo desta cidade esteve na consagração da basílica de Compostela, em 899.',
            'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Miradouro', 'lon' => -7.7897844, 'lat' => 41.1614992,
            'title' => 'Alto Douro Vinhateiro',
            'body' => 'Os socalcos de vinha sobre o Douro são Património Mundial desde 2001.',
            'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -7.744526, 'lat' => 41.2975428,
            'title' => 'Capela Nova de Vila Real',
            'body' => 'Atribuída a Nicolau Nasoni.',
            'source_url' => 'https://www.gronze.com/camino-portugues-interior/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -7.4671402, 'lat' => 41.738304,
            'title' => 'Ponte de Trajano',
            'body' => 'Ponte romana de Chaves, muito usada na Idade Média.',
            'source_url' => 'https://revistas.udc.gal/index.php/rotur/article/download/rotur.2022.16.2.9087/g9087_pdf/30943',
        ],
        ...$comum['highlights']['ourense'],
        ...$comum['highlights']['santiago'],
    ],
];
