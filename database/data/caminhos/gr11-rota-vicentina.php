<?php

/*
 * GR11, Caminho Histórico da Rota Vicentina: de Santiago do Cacém ao Cabo de São Vicente, a pé (11 etapas)
 * e de bicicleta (5). Traçado e coordenadas do OpenStreetMap (só o troço principal, sem as ligações).
 * Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$etapas = 'https://stingynomads.com/historical-way-rota-vicentina/';
$publico = 'http://fugas.publico.pt/Noticias/304780_rota-vicentina-abre-caminho-a-mais-de-300km-de-sul';
$vagamundos = 'https://www.vagamundos.pt/guia-rota-vicentina/';

$places = [
    'Santiago do Cacém' => [-8.6948, 38.0169],
    'Vale Seco' => [-8.69197, 37.92122],
    'Cercal do Alentejo' => [-8.674, 37.8013],
    'São Luís' => [-8.66394, 37.7164],
    'Odemira' => [-8.6422, 37.5976],
    'São Teotónio' => [-8.70716, 37.51147],
    'Odeceixe' => [-8.7702, 37.43323],
    'Aljezur' => [-8.80405, 37.31515],
    'Arrifana' => [-8.86506, 37.29594],
    'Carrapateira' => [-8.89497, 37.18405],
    'Vila do Bispo' => [-8.90961, 37.08298],
    'Cabo de São Vicente' => [-8.99661, 37.02262],
];

return [
    'kind' => 'gr',
    'osm_relations' => [7592697, 3353528],
    'name' => 'GR11 Rota Vicentina, Caminho Histórico',
    'starts_at' => 'Santiago do Cacém',
    'ends_at' => 'Cabo de São Vicente',
    'summary' => 'Do Alentejo ao ponto mais a sudoeste do continente, por montados, vales e vilas brancas, quase sempre pelo interior. É a parte da Rota Vicentina que se faz a pé e de bicicleta.',
    'best_season' => 'Março a maio, setembro a novembro',
    'position' => 101,
    'start' => $gr['start']($places, 'Santiago do Cacém'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            'stages' => $gr['stages']($places, array_slice(array_keys($places), 1)),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $gr['stages']($places, [
                'Cercal do Alentejo',
                'Odemira',
                'Aljezur',
                'Carrapateira',
                'Cabo de São Vicente',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'Uma rota nova por caminhos antigos',
            'body' => 'A Rota Vicentina abriu a 11 de maio de 2012, com cerca de 200 km entre Santiago do Cacém e o norte de Odeceixe. Juntou as associações Casas Brancas e Almargem, os municípios e o parque natural. O troço algarvio, até ao Cabo de São Vicente, estava previsto desde o início.',
            'source_label' => 'Público',
            'source_url' => $publico,
        ],
        [
            'title' => 'Dois percursos com o mesmo nome',
            'body' => 'O Caminho Histórico liga vilas e aldeias por caminhos rurais, e é o que tens aqui. O Trilho dos Pescadores vai junto ao mar, pelas falésias, e só se faz a pé.',
            'source_label' => 'Público',
            'source_url' => $publico,
        ],
        [
            'title' => 'Terras da Ordem de Santiago',
            'body' => 'Santiago do Cacém passou de vez para Portugal em 1217 e foi doada à Ordem de Santiago. Mais a sul, D. Paio Peres Correia, mestre da Ordem, tinha o castelo de Odemira em 1245, quando o deu ao bispo do Porto.',
            'source_label' => 'Wikipédia',
            'source_url' => 'https://pt.wikipedia.org/wiki/Odemira',
        ],
        [
            'title' => 'O fim do mundo antigo',
            'body' => 'O geógrafo grego Estrabão chamou Cabo Sagrado ao cabo onde a rota acaba e descreveu-o como o ponto mais ocidental do mundo habitado.',
            'source_label' => 'Wikipédia',
            'source_url' => 'https://pt.wikipedia.org/wiki/Cabo_de_S%C3%A3o_Vicente',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Quando ir',
                'body' => 'As melhores alturas são de meados de março a maio e de meados de setembro a meados de novembro. No verão faz muito calor e há pouca sombra.',
                'source_label' => 'Stingy Nomads',
                'source_url' => $etapas,
            ],
            [
                'title' => 'Água e comida',
                'body' => 'Em várias etapas não há onde comprar água nem comida entre o início e o fim. Sai com tudo o que precisas para o dia.',
                'source_label' => 'Stingy Nomads',
                'source_url' => $etapas,
            ],
            $gr['sleep'],
            $gr['marks'],
        ],
        'bike' => [
            [
                'title' => 'Pode fazer-se de bicicleta',
                'body' => 'O Caminho Histórico foi apresentado como percurso para fazer a pé ou de BTT. O Trilho dos Pescadores não: nesse só se anda a pé.',
                'source_label' => 'Público',
                'source_url' => $publico,
            ],
            $gr['bike'],
            $gr['sleep'],
            $gr['marks'],
        ],
    ],

    'points' => [
        $alert('Poucas camas em Vale Seco', [-8.69197, 37.92122], 'Vale Seco é uma aldeia pequena com muito poucas camas. Reserva cedo ou combina transporte.', $etapas, ['mode' => 'foot']),
        $alert('Muito sobe e desce até à Carrapateira', [-8.8285, 37.2953], 'Entre a Arrifana e a Carrapateira há muitas subidas e descidas. Sai cedo, sobretudo com calor.', $vagamundos),
        $alert('Vento no cabo', [-8.9396, 37.0744], 'A última etapa é muito aberta, com vento forte e sem serviços pelo meio. Leva água desde Vila do Bispo.', $vagamundos),

        $see('Castelo de Santiago do Cacém', [-8.69787, 38.01389], 'Monumento', 'Tomado pela primeira vez em 1158 e de vez em 1217. É Monumento Nacional desde 1910.', 'https://pt.wikipedia.org/wiki/Castelo_de_Santiago_do_Cac%C3%A9m'),
        $see('Ruínas de Miróbriga', [-8.68431, 38.00965], 'Monumento', 'Cidade romana à saída de Santiago do Cacém, com uma ponte e um hipódromo da mesma época.', 'https://www.openstreetmap.org/#map=17/38.00965/-8.68431'),
        $see('Miradouro do Castelo, em Odemira', [-8.64385, 37.59744], 'Miradouro', 'Fica onde esteve o castelo. A vila teve foral de D. Afonso III em 1256 e chegava ao mar pelo rio Mira.', 'https://pt.wikipedia.org/wiki/Odemira'),
        $see('Moinho de Odeceixe', [-8.7718, 37.43118], 'Miradouro', 'Moinho de vento no alto da vila, à entrada do Algarve.', 'https://www.openstreetmap.org/#map=17/37.43118/-8.7718'),
        $see('Castelo de Aljezur', [-8.80516, 37.31632], 'Monumento', 'Fundado no século X, no período islâmico, e tomado pelos cristãos nos anos 1240. O sismo de 1755 deixou-o muito danificado.', 'https://pt.wikipedia.org/wiki/Castelo_de_Aljezur'),
        $see('Praia da Arrifana', [-8.86529, 37.29262], 'Miradouro', 'Baía entre falésias, logo abaixo da aldeia. As ruínas da fortaleza ficam na ponta a norte.', $vagamundos),
        $see('Forte e igreja da Carrapateira', [-8.89519, 37.18455], 'Monumento', 'O forte foi feito em 1673 à volta da igreja, que é do século XVI e ainda mostra traços manuelinos.', 'https://en.wikipedia.org/wiki/Carrapateira,_Aljezur'),
        $see('Museu do Mar e da Terra', [-8.89343, 37.18401], 'Museu', 'Museu da vida da Carrapateira, entre a pesca e o campo.', $vagamundos),
        $see('Farol do Cabo de São Vicente', [-8.99652, 37.02291], 'Monumento', 'Acendeu-se em outubro de 1846, dentro de um convento franciscano do século XVI. A luz atual é de 1908.', 'https://en.wikipedia.org/wiki/Lighthouse_of_Cabo_de_S%C3%A3o_Vicente'),
    ],
];
