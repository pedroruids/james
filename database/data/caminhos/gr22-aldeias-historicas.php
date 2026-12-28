<?php

/*
 * GR22, Rota das Aldeias Históricas: de Belmonte a Sortelha, com a volta pelas doze aldeias, a pé (28 etapas)
 * e de bicicleta (13). Sem a extensão de 2023 a Espanha nem a variante GR22.1.
 * A relação do OpenStreetMap tem uma falha de 59 m entre Castelo Mendo e Almeida: OsmRouteGraph::closeGaps() fecha-a.
 * Traçado e coordenadas do OpenStreetMap. Os textos comuns e as funções estão em _gr.php.
 */

$gr = require __DIR__.'/_gr.php';
$see = $gr['see'];
$alert = $gr['alert'];

$rede = 'https://patrimonios.pt/en/aldeias-historicas-de-portugal/';
$oficial = 'https://aldeiashistoricasdeportugal.com/en/oferta-turistica/percursos/grande-rota-cycling/';
$wiki = 'https://pt.wikipedia.org/wiki/';

$places = [
    'Belmonte' => [-7.35127, 40.35833],
    'Sortelha' => [-7.21188, 40.33152],
    'Sabugal' => [-7.08965, 40.35183],
    'Alfaiates' => [-6.9129, 40.39056],
    'Malhada Sorda' => [-6.91402, 40.53603],
    'Castelo Mendo' => [-6.94859, 40.59451],
    'Almeida' => [-6.90657, 40.72608],
    'Almofala' => [-6.84759, 40.86124],
    'Castelo Rodrigo' => [-6.96472, 40.87667],
    'Cidadelhe' => [-7.11611, 40.91574],
    'Marialva' => [-7.23103, 40.90964],
    'Moreira de Rei' => [-7.32156, 40.83046],
    'Trancoso' => [-7.3491, 40.77849],
    'Muxagata' => [-7.46599, 40.65831],
    'Linhares da Beira' => [-7.46119, 40.54074],
    'Vale do Rossim' => [-7.58826, 40.40212],
    'Valezim' => [-7.71999, 40.35925],
    'Vide' => [-7.78401, 40.29541],
    'Piódão' => [-7.82476, 40.22955],
    'São Jorge da Beira' => [-7.78371, 40.16713],
    'Bogas de Cima' => [-7.71489, 40.07686],
    'Partida' => [-7.61478, 40.04419],
    'Castelo Novo' => [-7.49538, 40.07799],
    'Orca' => [-7.36696, 40.0493],
    'Idanha-a-Velha' => [-7.14384, 39.99684],
    'Monsanto' => [-7.11511, 40.03875],
    'Penamacor' => [-7.17126, 40.16893],
    'Meimão' => [-7.11926, 40.28276],
];

return [
    'kind' => 'gr',
    'osm_relations' => [1128446],
    'name' => 'GR22 Rota das Aldeias Históricas',
    'starts_at' => 'Belmonte',
    'ends_at' => 'Sortelha',
    'summary' => 'A volta às doze Aldeias Históricas de Portugal: castelos de fronteira, aldeias de granito e de xisto e a serra da Estrela pelo meio. São quase 570 km, para fazer de uma vez ou aos poucos.',
    'best_season' => 'Primavera e outono',
    'position' => 104,
    'start' => $gr['start']($places, 'Belmonte'),

    'plans' => [
        'foot' => [
            'activity_type' => 'hiking',
            // A última volta a Sortelha, onde o círculo fecha.
            'stages' => $gr['stages']($places, [...array_slice(array_keys($places), 1), 'Sortelha']),
        ],
        'bike' => [
            'activity_type' => 'mtb',
            'stages' => $gr['stages']($places, [
                'Sabugal',
                'Castelo Mendo',
                'Castelo Rodrigo',
                'Marialva',
                'Trancoso',
                'Linhares da Beira',
                'Valezim',
                'Piódão',
                'Bogas de Cima',
                'Castelo Novo',
                'Monsanto',
                'Penamacor',
                'Sortelha',
            ]),
        ],
    ],

    'story' => [
        [
            'title' => 'Doze aldeias, um programa',
            'body' => 'Em 1991 o Estado lançou um programa para recuperar aldeias do interior que perdiam gente. Começou com dez, onde se restauraram muralhas, casas e ruas. Belmonte e Trancoso entraram em 2003 e fecharam as doze.',
            'source_label' => 'Patrimónios',
            'source_url' => $rede,
        ],
        [
            'title' => 'A linha da fronteira',
            'body' => 'Durante muito tempo o Côa separou Portugal de Leão. Em 1297, o Tratado de Alcanices deu de vez a Portugal as terras além do rio, e vilas como Sabugal, Almeida e Castelo Rodrigo passaram a guardar a nova fronteira.',
            'source_label' => 'Wikipédia',
            'source_url' => $wiki.'Castelo_de_Castelo_Rodrigo',
        ],
        [
            'title' => 'Templários, judeus e um navegador',
            'body' => 'Em 1165, D. Afonso Henriques deu Monsanto e Idanha aos Templários. Belmonte guarda uma das comunidades judaicas mais antigas do país e é a terra de Pedro Álvares Cabral, cuja família recebeu o castelo no século XV.',
            'source_label' => 'Patrimónios',
            'source_url' => $rede,
        ],
        [
            'title' => 'Guerras até ao século XIX',
            'body' => 'Almeida foi praça-forte em estrela a partir de 1641. Na terceira invasão francesa, em agosto de 1810, o paiol do castelo explodiu, destruiu boa parte da vila e matou mais de 500 pessoas da guarnição.',
            'source_label' => 'History of War',
            'source_url' => 'https://www.historyofwar.org/articles/siege_almeida_1810.html',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'De uma vez ou por partes',
                'body' => 'A divisão oficial vai de aldeia em aldeia e tem troços de 80 km. Aqui estão partidos em dias que se andam a pé. Ao planear a tua rota podes escolher só um bocado, por exemplo de Monsanto a Sortelha.',
                'source_label' => 'Aldeias Históricas de Portugal',
                'source_url' => $oficial,
            ],
            [
                'title' => 'Leva sempre o GPX',
                'body' => 'O percurso já mudou em alguns sítios e a própria organização aconselha a seguir com GPS.',
                'source_label' => 'Aldeias Históricas de Portugal',
                'source_url' => $oficial,
            ],
            $gr['sleep'],
            $gr['marks'],
        ],
        'bike' => [
            [
                'title' => 'Uma grande travessia de BTT',
                'body' => 'A GR22 está homologada como Grande Travessia de BTT pela federação de ciclismo. Conta com dias duros na serra da Estrela e no Açor.',
                'source_label' => 'Aldeias Históricas de Portugal',
                'source_url' => $oficial,
            ],
            $gr['bike'],
            $gr['sleep'],
            $gr['marks'],
        ],
    ],

    'points' => [
        $alert('Serra alta, sem aldeias', [-7.4635, 40.5312], 'Depois de Linhares sobe-se à serra da Estrela, e até ao Sabugueiro são cerca de 35 km sem passar por nenhuma aldeia. A etapa acaba no Vale do Rossim, onde há um parque de campismo. Reserva, vê a meteorologia, leva comida e água e não vás com neve ou nevoeiro.'),
        $alert('Muitas horas até Idanha-a-Velha', [-7.36696, 40.0493], 'De Orca a Idanha-a-Velha são perto de 30 km por campo aberto, com muito calor no verão. Leva água para o dia todo.'),

        $see('Castelo de Belmonte', [-7.34804, 40.3593], 'Monumento', 'Castelo dos séculos XII e XIII, entregue à família Cabral no século XV. É Monumento Nacional desde 1927.', $wiki.'Castelo_de_Belmonte'),
        $see('Museu Judaico de Belmonte', [-7.35027, 40.35841], 'Museu', 'Conta a história de uma das comunidades judaicas mais antigas do país.', $rede),
        $see('Castelo de Sortelha', [-7.21652, 40.32871], 'Monumento', 'A aldeia de granito cabe quase toda dentro das muralhas. Teve foral de D. Sancho II em 1228.', $wiki.'Castelo_de_Sortelha'),
        $see('Castelo do Sabugal', [-7.09396, 40.35128], 'Monumento', 'Obras acabadas em 1303, no tempo de D. Dinis. No século XIX, o recinto serviu de cemitério.', $wiki.'Castelo_do_Sabugal'),
        $see('Castelo Mendo', [-6.9496, 40.59229], 'Monumento', 'Aldeia muralhada, com foral de D. Sancho II em 1229. Ainda tem a porta, muralhas e as ruínas da torre.', $wiki.'Castelo_de_Castelo_Mendo'),
        $see('Praça-forte de Almeida', [-6.90741, 40.7257], 'Monumento', 'Fortaleza em estrela dos séculos XVII e XVIII. Do castelo ficaram os alicerces, depois da explosão de 1810.', 'https://aldeiashistoricasdeportugal.com/en/aldeia/almeida'),
        $see('Castelo Rodrigo', [-6.96408, 40.87728], 'Monumento', 'Concelho desde 1209. Em 1664, os sitiantes espanhóis foram batidos ali perto, na batalha da Salgadela.', $wiki.'Castelo_de_Castelo_Rodrigo'),
        $see('Cidadela de Marialva', [-7.23176, 40.91353], 'Monumento', 'Foral de D. Afonso Henriques por volta de 1179. A cidadela ficou vazia depois de 1758 e hoje visita-se em ruínas.', $wiki.'Castelo_de_Marialva'),
        $see('Castelo de Trancoso', [-7.34753, 40.77939], 'Monumento', 'Já vem referido em 960. D. Dinis e Isabel de Aragão casaram em Trancoso em 1282.', $wiki.'Castelo_de_Trancoso'),
        $see('Castelo de Linhares da Beira', [-7.46376, 40.54051], 'Monumento', 'A vila teve foral em 1169. Os castelhanos tomaram o castelo em 1373.', $wiki.'Castelo_de_Linhares'),
        $see('Mondeguinho', [-7.58785, 40.41462], 'Miradouro', 'Aqui nasce o Mondego, o maior rio que corre só em Portugal.', 'https://www.openstreetmap.org/#map=17/40.41462/-7.58785'),
        $see('Sabugueiro', [-7.64091, 40.40234], 'Monumento', 'Aldeia de montanha, com as casas mais altas a cerca de 1120 metros.', $wiki.'Sabugueiro_(Seia)'),
        $see('Piódão', [-7.82452, 40.22927], 'Monumento', 'Aldeia de xisto em socalcos na serra do Açor. Em 1527 só tinha dois moradores registados.', $wiki.'Pi%C3%B3d%C3%A3o'),
        $see('Castelo Novo', [-7.49633, 40.07797], 'Monumento', 'O nome aparece pela primeira vez em 1208, no testamento que deixou a terra aos Templários.', $wiki.'Castelo_Novo'),
        $see('Catedral de Idanha-a-Velha', [-7.1446, 39.99631], 'Igreja / capela', 'Foi a cidade romana de Igaeditania e sede de bispo no tempo dos visigodos.', $rede),
        $see('Castelo de Monsanto', [-7.11402, 40.03591], 'Monumento', 'Castelo templário no alto de um monte de penedos, com as casas da aldeia metidas entre as rochas.', $wiki.'Castelo_de_Monsanto'),
        $see('Penamacor', [-7.17126, 40.16893], 'Monumento', 'Foral de D. Sancho I em 1199. O castelo guardava a fronteira.', $wiki.'Penamacor'),
        $see('Serra da Malcata', [-7.14394, 40.26919], 'Miradouro', 'Reserva natural criada em 1981 para proteger o lince-ibérico. A rota passa-lhe ao lado, no Meimão.', $wiki.'Reserva_Natural_da_Serra_da_Malcata'),
    ],
];
