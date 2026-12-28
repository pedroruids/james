<?php

/*
 * GR13, Via Algarviana: de Alcoutim ao Cabo de São Vicente, a pé (14 etapas, os setores oficiais) e de
 * bicicleta (5). Traçado e coordenadas do OpenStreetMap. Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$guia = 'https://www.portuguesetrails.com/sites/default/files/download/Via%20Algarviana%20-%20Guia%20de%20Campo%20-PT.pdf';
$hikelist = 'https://hikelist.com/hikes/via-algarviana';
$etapas = 'https://www.faroldiscover.pt/en/blog/via-algarviana-stages-guide';

$places = [
    'Alcoutim' => [-7.47255, 37.47001],
    'Balurcos' => [-7.50839, 37.42484],
    'Furnazinhas' => [-7.57481, 37.36313],
    'Vaqueiros' => [-7.72808, 37.38425],
    'Cachopo' => [-7.81726, 37.33308],
    'Barranco do Velho' => [-7.9373, 37.23741],
    'Salir' => [-8.04511, 37.2402],
    'Alte' => [-8.17539, 37.23606],
    'São Bartolomeu de Messines' => [-8.2869, 37.25608],
    'Silves' => [-8.43958, 37.18941],
    'Monchique' => [-8.55587, 37.31797],
    'Marmelete' => [-8.66801, 37.3107],
    'Bensafrim' => [-8.73556, 37.15587],
    'Vila do Bispo' => [-8.90961, 37.08298],
    'Cabo de São Vicente' => [-8.99661, 37.02262],
];

return [
    'kind' => 'gr',
    'osm_relations' => [2438730],
    'name' => 'GR13 Via Algarviana',
    'starts_at' => 'Alcoutim',
    'ends_at' => 'Cabo de São Vicente',
    'summary' => 'O Algarve de uma ponta à outra, pelo interior: do Guadiana ao Cabo de São Vicente, pela serra do Caldeirão, pelo barrocal e por Monchique, longe das praias.',
    'best_season' => 'Outubro a maio',
    'position' => 103,
    'start' => $gr['start']($places, 'Alcoutim'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            'stages' => $gr['stages']($places, array_slice(array_keys($places), 1)),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $gr['stages']($places, [
                'Vaqueiros',
                'Salir',
                'Silves',
                'Marmelete',
                'Cabo de São Vicente',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'Trazer gente ao interior',
            'body' => 'A Via Algarviana nasceu da associação ambiental Almargem, para levar caminhantes às terras do interior que estavam a perder população. Foi inaugurada a 29 de maio de 2009 como GR13, e em 2013 juntaram-se ligações à costa.',
            'source_label' => 'HikeList',
            'source_url' => $hikelist,
        ],
        [
            'title' => 'Antes dos romanos, e com eles',
            'body' => 'Logo no início há menires de cerca de 3500 a.C., no Lavajo, e a anta de Afonso Vicente. Vaqueiros, mais à frente, tem sinais de minas do tempo dos romanos e nasceu sobre um povoado árabe.',
            'source_label' => 'Guia de campo da Via Algarviana',
            'source_url' => $guia,
        ],
        [
            'title' => 'O contrabando no Guadiana',
            'body' => 'Em Alcoutim, o rio é a fronteira. O contrabando já vinha do século XIII e teve o auge entre os anos 30 e 60 do século XX. Vários postos da Guarda Fiscal de Alcoutim são de 1890.',
            'source_label' => 'Guia das rotas temáticas',
            'source_url' => 'https://www.slideshare.net/slideshow/via-algarviana-guiarotastematicas_a5-pdf/269387324',
        ],
        [
            'title' => 'O Algarve islâmico',
            'body' => 'Silves foi tomada em 1189 por D. Sancho I e perdida em 1191. Só em 1249, com D. Afonso III, ficou de vez em mãos cristãs. Os castelos de Salir e de Silves são dessa história.',
            'source_label' => 'Wikipédia',
            'source_url' => 'https://pt.wikipedia.org/wiki/Castelo_de_Silves',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Quando ir',
                'body' => 'Os melhores meses são março, abril, outubro e novembro. No verão não é aconselhável: há calor, pouca sombra e risco de incêndio.',
                'source_label' => 'HikeList',
                'source_url' => $hikelist,
            ],
            [
                'title' => 'Água e comida',
                'body' => 'Em várias etapas só há água e lojas no início e no fim. Leva o dia inteiro na mochila e não contes com fontes sem confirmar que a água é boa.',
                'source_label' => 'Guia de campo da Via Algarviana',
                'source_url' => $guia,
            ],
            [
                'title' => 'Dias compridos',
                'body' => 'Há etapas de 28 a 32 km com muita subida, como as de Messines a Silves e de Silves a Monchique. Podes dividi-las com transporte a meio. Em longos troços não há rede de telemóvel.',
                'source_label' => 'Farol Discover',
                'source_url' => $etapas,
            ],
            $gr['sleep'],
            $gr['marks'],
        ],
        'bike' => [
            [
                'title' => 'Uma travessia de BTT conhecida',
                'body' => 'O guia oficial tem uma parte para quem vai de bicicleta e propõe cinco dias. Os comboios do Algarve levam bicicletas e há ligações sinalizadas de três estações até à rota.',
                'source_label' => 'Guia de campo da Via Algarviana',
                'source_url' => $guia,
            ],
            $gr['bike'],
            $gr['sleep'],
            $gr['marks'],
        ],
    ],

    'points' => [
        $alert('Ribeira da Foupana', [-7.5229, 37.3943], 'Com chuva forte, a ribeira pode ficar perigosa ou impossível de passar. Pergunta em Balurcos ou nas Furnazinhas antes de ires.', $guia),
        $alert('Nada entre Cachopo e Barranco do Velho', [-7.81726, 37.33308], 'São cerca de 29 km pela serra do Caldeirão sem lojas nem cafés, e com pouca rede de telemóvel. Leva água e comida a mais.', $etapas),
        $alert('Passagem do Rio Seco', [-8.0175, 37.2363], 'Com o rio cheio pode ser preciso ir pela estrada alcatroada, que passa perto.', $guia),
        $alert('Lama no barrocal', [-8.0837, 37.2382], 'Na época das chuvas, cerca de 5 km entre Almarginho e Benafim ficam com muita lama.', $guia),
        $alert('Zonas de caça', [-7.47255, 37.47001], 'A rota atravessa zonas de caça. Nos dias de caça, usa roupa de cor viva e pergunta localmente por onde passar.', $hikelist),

        $see('Castelo de Alcoutim', [-7.47197, 37.47061], 'Monumento', 'Do fim do século XIII, frente a Espanha. Em 1371 assinou-se aqui a paz entre D. Fernando e Henrique II de Castela.', 'https://pt.wikipedia.org/wiki/Castelo_de_Alcoutim'),
        $see('Igreja Matriz de Vaqueiros', [-7.72748, 37.38407], 'Igreja / capela', 'No centro da aldeia. Perto fica o parque mineiro da Cova dos Mouros, que só abre com marcação.', $guia),
        $see('Museu Vivo do Linho', [-7.81817, 37.33367], 'Museu', 'Em Cachopo, sobre o trabalho do linho na serra.', 'https://www.openstreetmap.org/#map=17/37.33367/-7.81817'),
        $see('Castelo de Salir', [-8.04511, 37.2402], 'Monumento', 'Castelo muçulmano do século XII, tomado pelos cristãos por volta de 1250. Restam muros, com um pequeno museu.', 'https://pt.wikipedia.org/wiki/Castelo_de_Salir'),
        $see('Fontes de Alte', [-8.17323, 37.23764], 'Monumento', 'A Fonte Pequena tem azulejos com versos de Cândido Guerreiro, poeta nascido na aldeia em 1871. A Fonte Grande fica logo acima.', 'https://pt.wikipedia.org/wiki/Alte'),
        $see('Igreja Matriz de São Bartolomeu de Messines', [-8.28637, 37.25698], 'Igreja / capela', 'Refeita no início do século XVI, com colunas torcidas manuelinas. A fachada é de 1716.', 'https://pt.wikipedia.org/wiki/S%C3%A3o_Bartolomeu_de_Messines'),
        $see('Casa-Museu João de Deus', [-8.28649, 37.25722], 'Museu', 'João de Deus, poeta e autor da Cartilha Maternal, era de Messines.', 'https://pt.wikipedia.org/wiki/S%C3%A3o_Bartolomeu_de_Messines'),
        $see('Castelo de Silves', [-8.43756, 37.19164], 'Monumento', 'O grande castelo de arenito vermelho do Algarve islâmico. É Monumento Nacional desde 1910.', 'https://pt.wikipedia.org/wiki/Castelo_de_Silves'),
        $see('Sé de Silves', [-8.43856, 37.19003], 'Igreja / capela', 'A antiga catedral, mesmo abaixo do castelo.', 'https://www.openstreetmap.org/#map=17/37.19003/-8.43856'),
        $see('Convento do Desterro, em Monchique', [-8.55987, 37.31976], 'Monumento', 'Convento franciscano fundado em 1631, hoje em ruína. Vê-se por fora.', 'https://www.portugalresident.com/national-monument-abandoned/'),
        $see('Casa do Medronho', [-8.66943, 37.31204], 'Museu', 'Em Marmelete, sobre a aguardente de medronho da serra.', 'https://www.openstreetmap.org/#map=17/37.31204/-8.66943'),
        $see('Menires da Pedra Escorregadia', [-8.91809, 37.07096], 'Monumento', 'Menires pré-históricos junto ao caminho, à saída de Vila do Bispo.', 'https://www.openstreetmap.org/#map=17/37.07096/-8.91809'),
        $see('Farol do Cabo de São Vicente', [-8.99652, 37.02291], 'Monumento', 'Acendeu-se em outubro de 1846, dentro de um convento franciscano do século XVI. A luz atual é de 1908.', 'https://en.wikipedia.org/wiki/Lighthouse_of_Cabo_de_S%C3%A3o_Vicente'),
    ],
];
