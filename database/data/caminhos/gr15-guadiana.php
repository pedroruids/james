<?php

/*
 * GR15, Grande Rota do Guadiana: de Vila Real de Santo António a Mértola pela margem direita, a pé (6 etapas)
 * e de bicicleta (3). Sem a volta pela margem esquerda (Pomarão e Mina de São Domingos) nem o troço de Serpa.
 * Traçado e coordenadas do OpenStreetMap. Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$guia = 'https://www.guadianatrails.com/wp-content/uploads/2019/07/gr15-2.pdf';
$wiki = 'https://pt.wikipedia.org/wiki/';

$places = [
    'Vila Real de Santo António' => [-7.42, 37.186],
    'Junqueira' => [-7.47048, 37.25344],
    'Odeleite' => [-7.48883, 37.33424],
    'Álamo' => [-7.4435, 37.38639],
    'Alcoutim' => [-7.47255, 37.47001],
    'Roncão do Meio' => [-7.62581, 37.57006],
    'Mértola' => [-7.66064, 37.64204],
];

return [
    'kind' => 'gr',
    'osm_relations' => [9194845],
    'name' => 'GR15 Grande Rota do Guadiana',
    'starts_at' => 'Vila Real de Santo António',
    'ends_at' => 'Mértola',
    'summary' => 'Rio acima, da foz do Guadiana a Mértola, com Espanha sempre na outra margem: sapais e salinas, montes algarvios, castelos e portos antigos.',
    'best_season' => 'Outubro a maio',
    'position' => 107,
    'start' => $gr['start']($places, 'Vila Real de Santo António'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            'stages' => $gr['stages']($places, array_slice(array_keys($places), 1)),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $gr['stages']($places, ['Odeleite', 'Alcoutim', 'Mértola']),
        ],
    ],

    'story' => [
        [
            'title' => 'Uma vila feita em dois anos',
            'body' => 'Vila Real de Santo António foi mandada fazer de raiz pelo Marquês de Pombal. A primeira pedra é de 17 de março de 1774 e as obras acabaram a 13 de maio de 1776, com peças feitas fora e montadas no lugar, como na Baixa de Lisboa.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Vila_Real_de_Santo_Ant%C3%B3nio',
        ],
        [
            'title' => 'A estrada era o rio',
            'body' => 'O Guadiana foi durante séculos o caminho até ao interior. Em Montinho das Laranjeiras há ruínas do século I a.C. de quem negociava com os barcos que subiam a Mértola, e depois uma igreja cristã e uma casa islâmica no mesmo lugar.',
            'source_label' => 'Baixo Guadiana',
            'source_url' => 'https://baixoguadiana.com/en/territorio/patrimonio-edificado/ruinas-do-montinho-das-laranjeiras/',
        ],
        [
            'title' => 'Fronteira e Ordem de Santiago',
            'body' => 'Mértola foi conquistada em 1238 e entregue à Ordem de Santiago. Castro Marim caiu em 1242, e Alcoutim ganhou castelo no fim desse século para vigiar a outra margem.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Castelo_de_M%C3%A9rtola',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Quando ir',
                'body' => 'De outubro a maio. No verão, o calor do vale do Guadiana torna as etapas perigosas.',
                'source_label' => 'Guia da GR15',
                'source_url' => $guia,
            ],
            [
                'title' => 'De Alcoutim a Mértola',
                'body' => 'Neste troço os montes são muito pequenos. A etapa para no Roncão do Meio, a pouco mais de meio caminho: combina antes onde dormir, ou transporte.',
                'source_label' => 'Guia da GR15',
                'source_url' => $guia,
            ],
            $gr['sleep'],
            $gr['marks'],
        ],
        'bike' => [
            [
                'title' => 'Quando ir',
                'body' => 'De outubro a maio. No verão, o calor do vale do Guadiana torna as etapas perigosas.',
                'source_label' => 'Guia da GR15',
                'source_url' => $guia,
            ],
            $gr['bike'],
            $gr['sleep'],
            $gr['marks'],
        ],
    ],

    'points' => [
        $alert('Dias de caça', [-7.4457, 37.2179], 'De 15 de agosto a 28 de fevereiro caça-se às quintas, fins de semana e feriados. Nesses dias, usa roupa de cor viva e fica no caminho.', $guia),
        $alert('Passagem da ribeira do Vascão', [-7.5234, 37.5276], 'Passa-se a vau. Não atravesses com a ribeira cheia nem nas marés vivas.', $guia),

        $see('Farol de Vila Real de Santo António', [-7.41631, 37.18677], 'Monumento', 'Junto à foz do Guadiana, onde a rota começa.', $wiki.'Vila_Real_de_Santo_Ant%C3%B3nio'),
        $see('Centro pombalino', [-7.41571, 37.19506], 'Monumento', 'Ruas em quadrícula à volta da Praça Marquês de Pombal, feitas de 1774 a 1776.', $wiki.'Vila_Real_de_Santo_Ant%C3%B3nio'),
        $see('Castelo de Castro Marim', [-7.44201, 37.21854], 'Monumento', 'Conquistado em 1242 por D. Paio Peres Correia. Foi dado à Ordem de Cristo em 1319.', $wiki.'Castelo_de_Castro_Marim'),
        $see('Igreja de Odeleite', [-7.48627, 37.33459], 'Igreja / capela', 'Igreja do século XVI, no alto da aldeia.', $guia),
        $see('Museu do Rio', [-7.44758, 37.39753], 'Museu', 'Em Guerreiros do Rio, sobre a pesca, os barcos e o contrabando no Guadiana.', $guia),
        $see('Montinho das Laranjeiras', [-7.46059, 37.40466], 'Monumento', 'Ruínas romanas, uma igreja em cruz do século VI ou VII e uma casa islâmica. Apareceram com a cheia de 1876.', 'https://baixoguadiana.com/en/territorio/patrimonio-edificado/ruinas-do-montinho-das-laranjeiras/'),
        $see('Castelo de Alcoutim', [-7.47197, 37.47061], 'Monumento', 'Do fim do século XIII, frente a Espanha. Em 1371 assinou-se aqui a paz entre D. Fernando e Henrique II de Castela.', $wiki.'Castelo_de_Alcoutim'),
        $see('Castelo de Mértola', [-7.66439, 37.63814], 'Monumento', 'Torre de menagem acabada em 1292, com uma exposição sobre a vila visigótica e islâmica.', $wiki.'Castelo_de_M%C3%A9rtola'),
        $see('Igreja matriz de Mértola', [-7.66356, 37.63846], 'Igreja / capela', 'Foi feita como mesquita, no fim do século XII, e passou a igreja no século XIII. Ainda se lê a planta antiga.', 'https://en.wikipedia.org/wiki/Church_of_Nossa_Senhora_da_Anuncia%C3%A7%C3%A3o'),
    ],
];
