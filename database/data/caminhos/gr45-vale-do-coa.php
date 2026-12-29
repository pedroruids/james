<?php

/*
 * GR45, Grande Rota do Vale do Côa: da nascente, nos Fóios, ao Museu do Côa, a pé (9 etapas) e de bicicleta (4).
 * Quadrazais, Rapoula e Vilar Maior ficam ao lado do traçado do OpenStreetMap: por isso as etapas não são as oficiais.
 * Traçado e coordenadas do OpenStreetMap. Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$oficial = 'https://granderotadocoa.pt/a-pe/';
$centro = 'https://www.centerofportugal.com/article/the-great-route-of-coa-valley';
$arte = 'https://arte-coa.pt/en/history/';
$wiki = 'https://pt.wikipedia.org/wiki/';

$places = [
    'Nascente do Côa' => [-6.86473, 40.27711],
    'Quadrazais' => [-6.98768, 40.31318],
    'Sabugal' => [-7.08965, 40.35183],
    'Vale Longo' => [-7.01296, 40.46351],
    'Castelo Mendo' => [-6.94859, 40.59451],
    'Almeida' => [-6.90657, 40.72608],
    'Quinta Nova' => [-7.05629, 40.80149],
    'Cidadelhe' => [-7.11611, 40.91574],
    'Castelo Melhor' => [-7.06481, 41.02607],
    'Museu do Côa' => [-7.11248, 41.07984],
];

return [
    'kind' => 'gr',
    'osm_relations' => [2730388],
    'name' => 'GR45 Grande Rota do Vale do Côa',
    'starts_at' => 'Nascente do Côa',
    'ends_at' => 'Museu do Côa',
    'summary' => 'O rio Côa da nascente, na serra das Mesas, até às gravuras paleolíticas de Foz Côa. Castelos de fronteira, vales fundos, abutres e poucas aldeias pelo meio.',
    'best_season' => 'Primavera e outono',
    'position' => 105,
    'start' => $gr['start']($places, 'Nascente do Côa'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            'stages' => $gr['stages']($places, array_slice(array_keys($places), 1)),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $gr['stages']($places, [
                'Sabugal',
                'Castelo Mendo',
                'Quinta Nova',
                'Museu do Côa',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'As gravuras que pararam uma barragem',
            'body' => 'No fim de 1991, o arqueólogo Nelson Rebanda identificou a primeira rocha gravada, durante as obras de uma barragem no Côa. A descoberta foi conhecida em 1994 e em 1996 o governo abandonou a barragem e criou o parque arqueológico. A UNESCO fez do lugar Património Mundial a 2 de dezembro de 1998.',
            'source_label' => 'Arte do Côa',
            'source_url' => $arte,
        ],
        [
            'title' => 'O rio que foi fronteira',
            'body' => 'Sabugal, Castelo Mendo, Almeida e Castelo Melhor têm castelo porque o Côa separava Portugal de Leão. O Tratado de Alcanices, em 1297, deu a Portugal as terras da margem direita.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Castelo_do_Sabugal',
        ],
        [
            'title' => 'Um vale devolvido à natureza',
            'body' => 'A rota passa pela serra da Malcata e pela reserva da Faia Brava, com sobreiros, águias e abutres. Pelo caminho ainda há pombais, vinhas, olivais e amendoais.',
            'source_label' => 'Centro de Portugal',
            'source_url' => $centro,
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Quando ir',
                'body' => 'Primavera e outono. No inverno, o rio e as ribeiras podem cobrir o caminho e no verão o vale aquece muito.',
                'source_label' => 'Grande Rota do Vale do Côa',
                'source_url' => $oficial,
            ],
            [
                'title' => 'Dificuldade',
                'body' => 'A rota é dada como média a muito difícil, com encostas íngremes. Conta com 10 a 15 dias a pé, se quiseres ver as aldeias com calma.',
                'source_label' => 'Centro de Portugal',
                'source_url' => $centro,
            ],
            $gr['sleep'],
            $gr['marks'],
        ],
        'bike' => [
            [
                'title' => 'Três a seis dias',
                'body' => 'O site oficial propõe três etapas de BTT, de 50 a 80 km. Aqui estão quatro, para sobrar tempo para os castelos.',
                'source_label' => 'Grande Rota do Vale do Côa',
                'source_url' => 'https://granderotadocoa.pt/btt',
            ],
            $gr['bike'],
            $gr['sleep'],
            $gr['marks'],
        ],
    ],

    'points' => [
        $alert('Ribeiras sem ponte', [-6.8646, 40.2857], 'As passagens da ribeira do Boi e da ribeira das Cabras só se fazem na primavera e no verão, com pouca água. O pontão da Ponte Velha não tem guardas. No inverno há troços inundados.', $oficial),
        $alert('Quadrazais fica fora do traçado', [-6.98768, 40.31318], 'A etapa acaba junto à praia fluvial. A aldeia fica a pouco mais de um quilómetro, por um desvio sem marcas.', 'https://www.outdooractive.com/en/route/long-distance-hiking/centro/gr45-grande-rota-do-vale-do-coa/805832961/', ['mode' => 'foot']),
        $alert('Gravuras só com visita guiada', [-7.06481, 41.02607], 'Os núcleos de gravuras do parque arqueológico visitam-se com guia e com marcação. Marca no Museu do Côa antes de partires.', null),

        $see('Nascente do Côa', [-6.86473, 40.27711], 'Monumento', 'O rio nasce na serra das Mesas, perto dos Fóios, a mais de 1100 metros de altitude.', $centro),
        $see('Castelo do Sabugal', [-7.09396, 40.35128], 'Monumento', 'Obras acabadas em 1303, no tempo de D. Dinis. No século XIX, o recinto serviu de cemitério.', $wiki.'Castelo_do_Sabugal'),
        $see('Ponte de Sequeiros', [-7.00255, 40.47718], 'Monumento', 'Ponte antiga sobre o Côa, com uma torre a guardar a passagem.', 'https://www.openstreetmap.org/#map=17/40.47718/-7.00255'),
        $see('Castelo Mendo', [-6.9496, 40.59229], 'Monumento', 'Aldeia muralhada, com foral de D. Sancho II em 1229. Fica um pouco acima do traçado.', $wiki.'Castelo_de_Castelo_Mendo'),
        $see('Praça-forte de Almeida', [-6.90741, 40.7257], 'Monumento', 'Fortaleza em estrela dos séculos XVII e XVIII. Do castelo ficaram os alicerces, depois da explosão de 1810.', 'https://aldeiashistoricasdeportugal.com/en/aldeia/almeida'),
        $see('Arte rupestre da Faia', [-7.10232, 40.91421], 'Monumento', 'Pinturas e gravuras num vale fundo, perto de Cidadelhe e da reserva da Faia Brava.', 'https://www.openstreetmap.org/#map=16/40.91421/-7.10232'),
        $see('Castelo Melhor', [-7.06681, 41.0228], 'Monumento', 'Castelo de terra leonesa, com foral de Afonso IX em 1209. Passou para Portugal em 1297.', $wiki.'Castelo_de_Castelo_Melhor'),
        $see('Museu do Côa', [-7.11248, 41.07984], 'Museu', 'O fim da rota, sobre a foz do Côa no Douro. Explica as gravuras paleolíticas e é onde se marcam as visitas.', $arte),
    ],
];
