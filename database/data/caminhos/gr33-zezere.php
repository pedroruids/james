<?php

/*
 * GR33, Grande Rota do Zêzere: do Covão d'Ametade a Constância, a pé (17 etapas) e de bicicleta (8).
 * Traçado e coordenadas do OpenStreetMap. Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$rota = 'https://www.outdooractive.com/en/route/long-distance-hiking/centro/gr33-grande-rota-do-zezere-pedestrian-total-/40040019/';
$vagamundos = 'https://www.vagamundos.pt/visitar-rota-do-zezere-roteiro/';
$wiki = 'https://pt.wikipedia.org/wiki/';
$osm = 'https://www.openstreetmap.org/#map=17/';

$places = [
    'Covão d’Ametade' => [-7.588, 40.328],
    'Manteigas' => [-7.54087, 40.40056],
    'Valhelhas' => [-7.404, 40.403],
    'Terlamonte' => [-7.44185, 40.29894],
    'Peso' => [-7.56289, 40.19496],
    'Barroca' => [-7.71726, 40.10864],
    'Janeiro de Baixo' => [-7.80502, 40.04646],
    'Cambas' => [-7.84637, 40.00827],
    'Álvaro' => [-7.96535, 39.97554],
    'Madeirã' => [-8.04244, 39.9453],
    'Pedrógão Pequeno' => [-8.13123, 39.9034],
    'Barragem da Bouçã' => [-8.21904, 39.85354],
    'Foz de Alge' => [-8.27603, 39.82795],
    'Dornes' => [-8.26924, 39.77077],
    'Palhais' => [-8.1985, 39.76436],
    'Trutas' => [-8.20422, 39.67935],
    'Matagosa' => [-8.17759, 39.62434],
    'Souto' => [-8.23925, 39.5795],
    'Aldeia do Mato' => [-8.27284, 39.54311],
    'Constância' => [-8.33819, 39.47506],
];

return [
    'kind' => 'gr',
    'osm_relations' => [6544355],
    'name' => 'GR33 Grande Rota do Zêzere',
    'starts_at' => 'Covão d’Ametade',
    'ends_at' => 'Constância',
    'summary' => 'O rio Zêzere inteiro, da serra da Estrela até ao Tejo: vale glaciar, terras de minas, aldeias de xisto, meandros e as grandes albufeiras do Cabril e de Castelo de Bode.',
    'best_season' => 'Primavera e outono',
    'position' => 106,
    'start' => $gr['start']($places, 'Covão d’Ametade'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            'stages' => $gr['stages']($places, [
                'Manteigas',
                'Valhelhas',
                'Terlamonte',
                'Peso',
                'Barroca',
                'Janeiro de Baixo',
                'Álvaro',
                'Madeirã',
                'Pedrógão Pequeno',
                'Barragem da Bouçã',
                'Foz de Alge',
                'Dornes',
                'Palhais',
                'Trutas',
                'Matagosa',
                'Aldeia do Mato',
                'Constância',
            ]),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $gr['stages']($places, [
                'Valhelhas',
                'Peso',
                'Janeiro de Baixo',
                'Madeirã',
                'Foz de Alge',
                'Trutas',
                'Souto',
                'Constância',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'Um vale feito pelo gelo',
            'body' => 'O Zêzere nasce na serra da Estrela e corre primeiro por um vale em U perfeito, aberto por um glaciar. Manteigas, no fundo do vale, teve foral de D. Sancho I por volta de 1188.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Manteigas',
        ],
        [
            'title' => 'O volfrâmio da Panasqueira',
            'body' => 'No século XX, as minas da Panasqueira trouxeram trabalho e dinheiro a esta margem do rio. A atividade caiu muito depois da Segunda Guerra Mundial. No Cabeço do Pião ainda se veem os montes de escória da lavaria.',
            'source_label' => 'Aldeias do Xisto',
            'source_url' => 'https://www.aldeiasdoxisto.com/en/villages/zezere/barroca/',
        ],
        [
            'title' => 'Templários e Hospitalários',
            'body' => 'Dornes, Pedrógão Pequeno e Álvaro foram terras de ordens militares. Em 1174, D. Afonso Henriques deu Pedrógão Pequeno à Ordem do Hospital, e Álvaro foi comenda da Ordem de Malta.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Pedr%C3%B3g%C3%A3o_Pequeno',
        ],
        [
            'title' => 'O rio das barragens',
            'body' => 'A barragem de Castelo de Bode foi inaugurada em 1951 e a do Cabril em 1954. Mudaram o vale: caminhos antigos ficaram debaixo de água e a margem recortou-se em braços. A água que Lisboa bebe vem em boa parte de Castelo de Bode.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Barragem_de_Castelo_de_Bode',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Quando ir',
                'body' => 'Primavera e outono são o melhor para andar. No verão há praias fluviais pelo caminho, mas o interior aquece muito.',
                'source_label' => 'Vagamundos',
                'source_url' => $vagamundos,
            ],
            [
                'title' => 'Vê se há troços fechados',
                'body' => 'O guia da rota tem indicado alguns troços como fechados, sem data. Antes de ires, confirma com as Aldeias do Xisto (+351 275 037 393) ou com a câmara do concelho.',
                'source_label' => 'Outdooractive',
                'source_url' => $rota,
            ],
            $gr['sleep'],
            $gr['marks'],
        ],
        'bike' => [
            [
                'title' => 'A pé, de BTT ou de canoa',
                'body' => 'A rota foi pensada para ser feita a pé, de bicicleta de montanha e, em partes, de canoa. Tem 13 estações onde se pode trocar de modo.',
                'source_label' => 'Outdooractive',
                'source_url' => $rota,
            ],
            $gr['bike'],
            $gr['sleep'],
            $gr['marks'],
        ],
    ],

    'points' => [
        $alert('Troço dado como fechado antes de Valhelhas', [-7.43, 40.3918], 'O guia da rota tem marcado como fechado o troço entre Vale de Amoreira e Valhelhas. Não sabemos se já reabriu: confirma antes de ires.', $rota, ['confirmed' => false]),
        $alert('Troço dado como fechado na zona das minas', [-7.7055, 40.1354], 'O guia da rota tem marcado como fechado o troço entre o Cabeço do Pião e a Barroca. Não sabemos se já reabriu: confirma antes de ires.', $rota, ['confirmed' => false]),
        $alert('Troço dado como fechado na Atalaia', [-8.19072, 39.76095], 'O guia da rota tem marcado como fechado o troço entre a Atalaia Norte e a Atalaia Sul, a seguir a Palhais. Confirma antes de ires.', $rota, ['confirmed' => false]),

        $see('Covão d’Ametade', [-7.588, 40.328], 'Miradouro', 'Prado com bétulas aos pés do Cântaro Magro, onde o Zêzere começa.', $vagamundos),
        $see('Igreja de Santa Maria, em Manteigas', [-7.53773, 40.4031], 'Igreja / capela', 'A matriz da vila, no fundo do vale glaciar.', $vagamundos),
        $see('Gravuras rupestres da Barroca', [-7.72383, 40.1113], 'Monumento', 'Do outro lado do rio, por uma ponte pedonal. Os achados da zona podem ter 12 a 20 mil anos.', 'https://www.aldeiasdoxisto.com/en/villages/zezere/barroca/'),
        $see('Praia fluvial de Janeiro de Baixo', [-7.80131, 40.04709], 'Miradouro', 'Num dos grandes meandros do Zêzere.', $osm.'40.04709/-7.80131'),
        $see('Igreja Velha de Cambas', [-7.84451, 40.00827], 'Igreja / capela', 'Junto à ponte e à praia fluvial.', $osm.'40.00827/-7.84451'),
        $see('Álvaro', [-7.9661, 39.97583], 'Igreja / capela', 'Aldeia branca numa crista sobre o rio, com igreja, Misericórdia e muitas capelas. Foi sede de concelho de 1514 a 1836.', $wiki.'%C3%81lvaro_(Oleiros)'),
        $see('Ponte Filipina do Cabril', [-8.13953, 39.90489], 'Monumento', 'Feita entre 1607 e 1610. Até haver barragem, em 1954, era a única passagem para Pedrógão Grande.', 'https://www.aldeiasdoxisto.com/en/xistopedia/philippine-bridge/'),
        $see('Miradouro da Barragem da Bouçã', [-8.21813, 39.8552], 'Miradouro', 'Vista sobre a barragem que fica entre o Cabril e Castelo de Bode.', $osm.'39.8552/-8.21813'),
        $see('Torre de Dornes', [-8.26941, 39.77146], 'Monumento', 'Torre de cinco lados ligada aos Templários, numa língua de terra dentro da albufeira. No século XVI passou a torre sineira.', $wiki.'Torre_de_Dornes'),
        $see('Cascata do Penedo Furado', [-8.1654, 39.62836], 'Miradouro', 'Quedas de água e passadiços, junto a uma praia fluvial.', $osm.'39.62836/-8.1654'),
        $see('Miradouro da Aldeia do Mato', [-8.27519, 39.54565], 'Miradouro', 'Sobre a albufeira de Castelo de Bode, com praia fluvial em baixo.', $osm.'39.54565/-8.27519'),
        $see('Casa Memória de Camões', [-8.33772, 39.47494], 'Museu', 'Diz a tradição que Luís de Camões viveu desterrado em Constância, por volta de 1548 a 1550.', 'https://en.wikipedia.org/wiki/Const%C3%A2ncia'),
        $see('Igreja de Nossa Senhora dos Mártires', [-8.33798, 39.47759], 'Igreja / capela', 'A matriz de Constância, de 1636, no alto da vila onde o Zêzere entra no Tejo.', 'https://www.infopedia.pt/artigos/$constancia'),
    ],
];
