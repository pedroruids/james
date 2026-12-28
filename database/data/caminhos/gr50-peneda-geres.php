<?php

/*
 * GR50, Grande Rota Peneda-Gerês: da Ameijoeira a Tourém, só a pé (11 etapas; as 19 oficiais são mais curtas).
 * De bicicleta não há plano: o percurso é pedestre e a travessia de BTT do parque segue outro traçado.
 * Traçado e coordenadas do OpenStreetMap. Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$oficial = 'https://www.walkingpenedageres.pt/pt/grande-rota/';
$praticas = 'https://www.walkingpenedageres.pt/documents/93/GR50_-_Guia_de_Boas_Pr%C3%A1ticas_A5.pdf';
$btt = 'https://www.must.jornaldenegocios.pt/prazeres/lugares/detalhe/quatro-dias-a-atravessar-o-geres-em-bicicleta-uma-aventura-diferente-para-este-verao';

$places = [
    'Ameijoeira' => [-8.15739, 41.98629],
    'Castro Laboreiro' => [-8.15934, 42.03053],
    'Peneda' => [-8.22087, 41.9744],
    'Soajo' => [-8.26265, 41.87454],
    'Lindoso' => [-8.19973, 41.86545],
    'Germil' => [-8.26538, 41.78392],
    'Campo do Gerês' => [-8.19847, 41.75879],
    'Gerês' => [-8.16309, 41.72736],
    'Fafião' => [-8.08943, 41.70422],
    'São Lourenço' => [-8.02439, 41.70971],
    'Outeiro' => [-7.94459, 41.78764],
    'Tourém' => [-7.8975, 41.90677],
];

return [
    'kind' => 'gr',
    'osm_relations' => [11168716],
    'name' => 'GR50 Grande Rota Peneda-Gerês',
    'starts_at' => 'Ameijoeira',
    'ends_at' => 'Tourém',
    'summary' => 'A travessia do único parque nacional português, de ponta a ponta: calçadas medievais, espigueiros, aldeias de granito e serra alta. Faz-se só a pé.',
    'best_season' => 'Primavera e outono',
    'position' => 102,
    'start' => $gr['start']($places, 'Ameijoeira'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            'stages' => $gr['stages']($places, array_slice(array_keys($places), 1)),
        ],
    ],

    'story' => [
        [
            'title' => 'O único parque nacional',
            'body' => 'O Parque Nacional da Peneda-Gerês foi criado em 1971 e continua a ser o único parque nacional do país. Tem cerca de 70 mil hectares, da serra da Peneda ao planalto da Mourela.',
            'source_label' => 'Wikipédia',
            'source_url' => 'https://pt.wikipedia.org/wiki/Parque_Nacional_da_Peneda-Ger%C3%AAs',
        ],
        [
            'title' => 'Pastores, romeiros e contrabandistas',
            'body' => 'A rota junta calçadas medievais, trilhos de pastores, caminhos das mudanças de casa entre o inverno e o verão, caminhos de romaria e rotas do contrabando com a Galiza.',
            'source_label' => 'Walking Peneda-Gerês',
            'source_url' => $oficial,
        ],
        [
            'title' => 'O milho e os espigueiros',
            'body' => 'Quando o cultivo do milho cresceu, foi preciso guardá-lo da chuva e dos animais. Por isso há eiras comunitárias cheias de espigueiros de granito. O mais antigo do Soajo é de 1782 e alguns ainda se usam.',
            'source_label' => 'Infopédia',
            'source_url' => 'https://www.infopedia.pt/artigos/$soajo',
        ],
        [
            'title' => 'A aldeia debaixo de água',
            'body' => 'Vilarinho da Furna, perto do Campo do Gerês, ficou submersa pela barragem. Tinha cerca de 300 habitantes e o último saiu em 1971. Em anos de seca, as casas e os caminhos voltam a aparecer.',
            'source_label' => 'Wikipédia',
            'source_url' => 'https://pt.wikipedia.org/wiki/Vilarinho_da_Furna',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Etapas mais curtas, se quiseres',
                'body' => 'A divisão oficial tem 19 etapas de cerca de 10 km. Aqui juntámo-las em 11 dias. Ao planear a tua rota podes escolher mais dias.',
                'source_label' => 'Walking Peneda-Gerês',
                'source_url' => $oficial,
            ],
            [
                'title' => 'Regras do parque',
                'body' => 'Não acampes fora dos parques de campismo sem autorização do ICNF, não faças lume e deixa os portões como os encontraste. Pode haver cães a guardar o gado: observa os animais de longe.',
                'source_label' => 'Guia de boas práticas da GR50',
                'source_url' => $praticas,
            ],
            [
                'title' => 'Antes de sair de casa',
                'body' => 'Vê a meteorologia e o risco de incêndio no IPMA e não vás em dias de risco elevado, com nevoeiro, neve ou vento forte. Não vás só, e diz a alguém por onde andas. Emergência: 112.',
                'source_label' => 'Guia de boas práticas da GR50',
                'source_url' => $praticas,
            ],
            $gr['sleep'],
            [
                'title' => 'E de bicicleta?',
                'body' => 'A GR50 é um percurso pedestre. Quem atravessa o parque de BTT segue outro traçado, por estradões e estrada, também entre Tourém e Castro Laboreiro. Ainda não o temos aqui.',
                'source_label' => 'Must',
                'source_url' => $btt,
            ],
        ],
    ],

    'points' => [
        $alert('Tempo de serra', [-8.15739, 41.98629], 'O tempo muda depressa em toda a rota. Evita os dias de chuva, nevoeiro, neve ou vento forte e leva água e comida para o dia inteiro.', $praticas),
        $alert('Cascatas perigosas', [-8.12987, 41.72379], 'As cascatas e lagoas do parque não estão preparadas para banhos e há risco de queda. Vê-as dos miradouros.', $praticas),
        $alert('Gado e cães de guarda', [-7.95113, 41.84112], 'Há zonas de pasto com gado e cães de pastor, sobretudo no planalto até Tourém. Passa ao largo e deixa os portões como os encontraste.', $praticas),

        $see('Castelo de Castro Laboreiro', [-8.15838, 42.02277], 'Monumento', 'Conquistado em 1141 por D. Afonso Henriques e refeito por volta de 1290, no tempo de D. Dinis.', 'https://pt.wikipedia.org/wiki/Castelo_de_Castro_Laboreiro'),
        $see('Santuário da Senhora da Peneda', [-8.22315, 41.97444], 'Igreja / capela', 'Igreja acabada em 1875, ao cimo de uma escadaria com cerca de 300 metros e 20 capelas. É Monumento Nacional desde 2023. A romaria é na primeira semana de setembro.', 'https://pt.wikipedia.org/wiki/Santu%C3%A1rio_de_Nossa_Senhora_da_Peneda'),
        $see('Anta do Mezio', [-8.31347, 41.88425], 'Monumento', 'Monumento funerário pré-histórico, à beira de uma das portas do parque.', 'https://www.openstreetmap.org/#map=17/41.88425/-8.31347'),
        $see('Espigueiros do Soajo', [-8.26221, 41.87231], 'Monumento', 'São 24 espigueiros de pedra numa laje de granito, à volta da eira de todos. O mais antigo é de 1782.', 'https://www.infopedia.pt/artigos/$soajo'),
        $see('Pelourinho do Soajo', [-8.26432, 41.87385], 'Monumento', 'Diz a tradição que mostra um pão a arrefecer na ponta de uma lança: era o tempo que os fidalgos podiam ficar na vila.', 'https://www.infopedia.pt/artigos/$soajo'),
        $see('Castelo de Lindoso', [-8.19924, 41.86708], 'Monumento', 'Feito no tempo de D. Afonso III para guardar a fronteira e reforçado por D. Dinis a partir de 1278.', 'https://pt.wikipedia.org/wiki/Castelo_de_Lindoso'),
        $see('Espigueiros de Lindoso', [-8.20003, 41.86621], 'Monumento', 'Cerca de 50 espigueiros aos pés do castelo. Os mais antigos são do século XVII.', 'https://atlasobscura.com/places/espigueros-of-lindoso'),
        $see('Museu de Vilarinho da Furna', [-8.19698, 41.75039], 'Museu', 'Abriu em 1989 e conta a vida da aldeia que a barragem cobriu em 1971.', 'https://pt.wikipedia.org/wiki/Vilarinho_da_Furna'),
        $see('Museu da Geira', [-8.19746, 41.75084], 'Museu', 'A Geira é a estrada romana de Braga a Astorga. No parque ainda se veem a calçada e os marcos das milhas.', 'https://pt.wikipedia.org/wiki/Parque_Nacional_da_Peneda-Ger%C3%AAs'),
        $see('Miradouro das Rocas', [-8.13106, 41.71532], 'Miradouro', 'Vista sobre o vale do Arado, entre o Gerês e a Ermida.', 'https://www.openstreetmap.org/#map=17/41.71532/-8.13106'),
        $see('Miradouro de Fafião', [-8.09071, 41.70589], 'Miradouro', 'Penedo de granito a que se chega por uma pequena ponte de ferro. Não é para quem tem vertigens.', $btt),
        $see('Mosteiro de Santa Maria das Júnias', [-7.94207, 41.83132], 'Monumento', 'Mosteiro da primeira metade do século XII, num vale escondido abaixo de Pitões. O último monge ficou como pároco da aldeia em 1834.', 'https://pt.wikipedia.org/wiki/Mosteiro_de_Santa_Maria_das_J%C3%BAnias'),
        $see('Cascata de Pitões das Júnias', [-7.95003, 41.82979], 'Miradouro', 'Vê-se do miradouro, a pouca distância do mosteiro.', 'https://www.openstreetmap.org/#map=17/41.82979/-7.95003'),
        $see('Tourém', [-7.89834, 41.90412], 'Igreja / capela', 'Aldeia rodeada por Espanha em três lados. Foi vila e sede de concelho até ao início do século XIX.', 'https://pt.wikipedia.org/wiki/Tour%C3%A9m'),
    ],
];
