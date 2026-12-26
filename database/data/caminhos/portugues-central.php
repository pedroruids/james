<?php

/*
 * Caminho Português Central, do Porto a Santiago, a pé (11 etapas) e de
 * bicicleta (4). O traçado vem da relação 12786090 do OpenStreetMap ("Caminho
 * Português de Santiago", que começa em Coimbra); cortamos no Porto e
 * dividimos pelas localidades habituais de fim de etapa. As localidades são
 * aproximadas: o corte faz-se no ponto do traçado mais próximo.
 *
 * As datas e os factos têm a fonte ao lado; ao publicar uma lenda, diz-se que o é.
 */

$gronze = 'https://www.gronze.com/articulos/historia-camino-portugues-15259';
$barcelos = 'https://www.cm-barcelos.pt/wp-content/uploads/2019/01/Guia-do-Caminho-Português-de-Santiago-Etapas-de-Barcelos.pdf';
$altoMinho = 'https://www.altominho.pt/fotos/editor2/experiencias/r003_romano.pdf';
$riasBaixas = 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1';
$labruja = 'https://santiagoways.com/pt/etapa-de-ponte-da-lima-a-rubiaes/';
$vivecamino = 'https://vivecamino.com/que-ver-camino-portugues-no-565/amp/';

$porto = ['name' => 'Porto (Sé)', 'lon' => -8.6111, 'lat' => 41.1429];
$santiago = ['to' => 'Santiago de Compostela', 'lon' => -8.5446, 'lat' => 42.8806];
$barcelosEnd = ['to' => 'Barcelos', 'lon' => -8.6189, 'lat' => 41.5312];
$tui = ['to' => 'Tui', 'lon' => -8.6441, 'lat' => 42.0470];
$pontevedra = ['to' => 'Pontevedra', 'lon' => -8.6448, 'lat' => 42.4316];

return [
    'osm_relations' => [12786090],
    'name' => 'Caminho Português Central',
    'starts_at' => 'Porto',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'Do Porto a Santiago por Barcelos, Ponte de Lima, Tui, Pontevedra e Padrón. É a grande rota portuguesa, com vilas históricas, pontes medievais e uma só subida exigente, a serra da Labruja.',
    'best_season' => 'Maio e setembro',
    'position' => 1,
    'start' => $porto,

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => [
                ['to' => 'Vilarinho', 'lon' => -8.6730, 'lat' => 41.3150],
                $barcelosEnd,
                ['to' => 'Ponte de Lima', 'lon' => -8.5836, 'lat' => 41.7672],
                ['to' => 'Rubiães', 'lon' => -8.6197, 'lat' => 41.8888],
                $tui,
                ['to' => 'O Porriño', 'lon' => -8.6201, 'lat' => 42.1614],
                ['to' => 'Redondela', 'lon' => -8.6096, 'lat' => 42.2837],
                $pontevedra,
                ['to' => 'Caldas de Reis', 'lon' => -8.6427, 'lat' => 42.6045],
                ['to' => 'Padrón', 'lon' => -8.6596, 'lat' => 42.7384],
                $santiago,
            ],
        ],
        'bike' => [
            'activity_type' => 'mtb',
            // https://www.elcaminoconcorreos.com/pt/blog/o-caminho-portugues-de-bicicleta-etapas-e-dicas
            'stages' => [$barcelosEnd, $tui, $pontevedra, $santiago],
            'detours' => [[
                'from' => ['name' => 'Início do desvio da Labruja', 'lon' => -8.6017175, 'lat' => 41.8468295],
                'to' => ['name' => 'Fim do desvio da Labruja', 'lon' => -8.6261054, 'lat' => 41.8886338],
                'line' => json_decode((string) file_get_contents(__DIR__.'/desvios/labruja.json'), true)['coordinates'],
            ]],
        ],
    ],

    'story' => [
        [
            'title' => 'A grande rota portuguesa',
            'body' => 'O Caminho Central ganhou peso no século XII, com a independência de Portugal, e aproveitou estradas romanas. A via XVI ligava Lisboa a Braga. A via XIX seguia de Braga para norte e coincide com o Caminho entre Ponte de Lima e Padrón.',
            'source_label' => 'Gronze',
            'source_url' => $gronze,
        ],
        [
            'title' => 'Uma rainha, um rei e um príncipe',
            'body' => "Por aqui passaram a rainha Santa Isabel, em 1325, e D. Manuel I, em 1502. Em 1669 foi a vez de Cosme III de Médici.\n\nNo século XIX, quando as peregrinações quase tinham desaparecido, mais de 80% dos peregrinos estrangeiros em Santiago eram portugueses.",
            'source_label' => 'Área Santiago',
            'source_url' => 'https://www.santiagoturismo.com/files/2017/02/alendocamino.pdf',
        ],
        [
            'title' => 'A lenda da barca',
            'body' => 'Segundo a tradição, os discípulos levaram o corpo do apóstolo Tiago por mar até Iria Flavia, hoje Padrón, a uma etapa de Santiago. A pedra onde a barca teria sido amarrada, o Pedrón, é uma ara romana dedicada a Neptuno e está na igreja de Santiago de Padrón.',
            'source_label' => 'Turismo de Galicia',
            'source_url' => 'https://blog.turismo.gal/?p=8646',
        ],
        [
            'title' => 'O galo de Barcelos',
            'body' => 'O Cruzeiro do Galo, do século XIV, evoca o peregrino salvo da forca por um galo assado que cantou. A mesma lenda conta-se em Santo Domingo de la Calzada, no Caminho Francês, e é provável que as duas tenham a mesma origem.',
            'source_label' => 'Vivecamino',
            'source_url' => 'https://vivecamino.com/el-milagro-del-gallo-y-la-gallina-una-de-las-leyendas-mas-conocidas-del-camino-no-173/',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Credencial e Compostela',
                'body' => 'Leva a credencial em papel e carimba-a duas vezes por dia no troço final. A pé, a Compostela pede pelo menos os últimos 100 km. Os carimbos do james são uma recordação e não substituem a credencial.',
                'source_label' => 'Vivecamino',
                'source_url' => 'https://vivecamino.com/la-peregrinacion/la-compostela/',
            ],
            [
                'title' => 'Onde dormir',
                'body' => 'Os albergues públicos não aceitam reservas e, em regra, só deixam ficar uma noite. Os privados aceitam reserva, o que ajuda em maio, agosto e setembro.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-de-santiago/albergues-peregrinos',
            ],
            [
                'title' => 'Quantos quilómetros por dia',
                'body' => 'Se é a primeira vez, conta com 15 a 20 km por dia. As etapas mais compridas podem dividir-se no planeador, depois de criares a tua rota.',
                'source_label' => 'Albergues Camino Santiago',
                'source_url' => 'https://www.alberguescaminosantiago.com/consejos/kilometros-dia-camino-santiago/',
            ],
        ],
        'bike' => [
            [
                'title' => 'Credencial e Compostela',
                'body' => 'De bicicleta, a Compostela pede pelo menos os últimos 200 km. Por isso convém começar no Porto. Leva a credencial em papel e carimba-a duas vezes por dia. Os carimbos do james são uma recordação e não a substituem.',
                'source_label' => 'Vivecamino',
                'source_url' => 'https://vivecamino.com/la-peregrinacion/la-compostela/',
            ],
            [
                'title' => 'Onde dormir',
                'body' => 'Nos albergues públicos, quem vai a pé costuma ter prioridade até às 20h. De bicicleta, é mais seguro reservar num albergue privado e perguntar onde fica a bicicleta.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/camino-de-santiago/albergues-peregrinos',
            ],
            [
                'title' => 'Que bicicleta levar',
                'body' => 'Este plano segue o traçado a pé, com terra, pedra e calçada, e por isso pede BTT ou gravel. Só sai para a estrada na Labruja. Noutros pontos há escadas ou ruas de sentido único: desmonta ou contorna, e segue os sinais. Dá prioridade a quem vai a pé.',
                'source_label' => 'Pilgrim',
                'source_url' => 'https://www.pilgrim.es/planificar/camino-santiago-bicicleta/',
            ],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -8.6021, 'lat' => 41.8470,
            'title' => 'Subida da Labruja',
            'body' => 'É a subida mais dura deste Caminho: 315 m em 4,2 km, por piso de pedra. Leva água, porque não há serviços até Rubiães.',
            'source_url' => $labruja,
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.6017175, 'lat' => 41.8468295, 'confirmed' => false,
            'title' => 'Desvio por estrada na Labruja',
            'body' => 'O traçado a pé tem degraus de rocha, onde é preciso levar a bicicleta às costas. Este plano segue pela M-522 e pela N-201 até Rubiães. A N-201 tem trânsito: vai pela berma e com luzes.',
            'source_url' => $labruja,
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.6124, 'lat' => 41.1424,
            'title' => 'Escadas à saída da Sé do Porto',
            'body' => 'O traçado desce as Escadas do Colégio, com cerca de 90 degraus. Desce à mão ou contorna pelas ruas até à Ribeira.',
            'source_url' => 'https://www.openstreetmap.org/relation/12786090',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.6448, 'lat' => 42.0336,
            'title' => 'Escadas na Fortaleza de Valença',
            'body' => 'Há escadas à saída da fortaleza e outras curtas no centro de Tui. Desmonta nesses pontos.',
            'source_url' => 'https://www.openstreetmap.org/relation/12786090',
        ],
        [
            'kind' => 'alert', 'lon' => -8.6441, 'lat' => 42.0470,
            'title' => 'Muda a hora em Espanha',
            'body' => 'Em Tui é mais uma hora do que em Portugal. Conta com isso para o check-in e para as lojas.',
        ],

        // O que ver, do Porto a Santiago. Coordenadas do OpenStreetMap.
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.61131, 'lat' => 41.14280,
            'title' => 'Sé do Porto',
            'body' => 'Românica, reconstruída no século XII pelo bispo D. Hugo, com claustro gótico de 1385. É o ponto de partida.',
            'source_url' => 'https://www.infopedia.pt/artigos/$se-catedral-do-porto',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.67214, 'lat' => 41.42334,
            'title' => 'Igreja de São Pedro de Rates',
            'body' => 'Românica, do início do século XII. Foi igreja do primeiro mosteiro de Cluny em Portugal.',
            'source_url' => 'https://www.infopedia.pt/artigos/$igreja-matriz-de-rates',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.62228, 'lat' => 41.52682,
            'title' => 'Capela da Senhora da Ponte',
            'body' => 'Do século XIV, em Barcelinhos, com vestígios de um lava-pés para peregrinos.',
            'source_url' => $barcelos,
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.62229, 'lat' => 41.52751,
            'title' => 'Ponte medieval de Barcelos',
            'body' => 'Construída entre 1325 e 1328 sobre o Cávado.',
            'source_url' => $barcelos,
        ],
        [
            'kind' => 'highlight', 'category' => 'Museu', 'lon' => -8.62185, 'lat' => 41.52818,
            'title' => 'Cruzeiro do Galo',
            'body' => 'Cruzeiro do século XIV, no Paço dos Condes, que evoca a lenda do galo. O paço é do século XV.',
            'source_url' => $barcelos,
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.61923, 'lat' => 41.53179,
            'title' => 'Templo do Bom Jesus da Cruz',
            'body' => 'Ligado a uma cruz tida como milagrosa, de 1504. O templo atual abriu em 1710.',
            'source_url' => $barcelos,
        ],
        [
            'kind' => 'highlight', 'category' => 'Albergue', 'lon' => -8.62887, 'lat' => 41.60213,
            'title' => 'Casa da Recoleta',
            'body' => 'Antiga casa de acolhimento de peregrinos, em Tamel. Hoje é albergue.',
            'source_url' => $barcelos,
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.58624, 'lat' => 41.76915,
            'title' => 'Ponte de Ponte de Lima',
            'body' => 'Tem um troço romano, do tempo de Augusto, e arcos góticos de cerca de 1362.',
            'source_url' => 'https://www.infopedia.pt/artigos/$ponte-medieval-de-ponte-de-lima',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.58754, 'lat' => 41.77002,
            'title' => 'Capela do Anjo da Guarda',
            'body' => 'Gótica, do final do século XIII, na margem direita do Lima.',
            'source_url' => $altoMinho,
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.59350, 'lat' => 41.84184,
            'title' => 'Santuário do Senhor do Socorro',
            'body' => 'Na Labruja, com irmandade do século XVI, talha rococó e ex-votos.',
            'source_url' => $altoMinho,
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.6450, 'lat' => 42.0305,
            'title' => 'Fortaleza de Valença',
            'body' => 'Praça-forte do século XIII sobre o Minho, com muralhas dos séculos XVII e XVIII.',
            'source_url' => $vivecamino,
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.64440, 'lat' => 42.04594,
            'title' => 'Catedral de Tui',
            'body' => 'Do século XII, românica com acrescentos góticos.',
            'source_url' => $vivecamino,
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.63743, 'lat' => 42.08625,
            'title' => 'Ponte das Febres',
            'body' => 'Onde São Telmo terá adoecido com febre, em 1251.',
            'source_url' => $riasBaixas,
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.61097, 'lat' => 42.22959,
            'title' => 'Miliário do Santiaguiño de Antas',
            'body' => 'Marco de estrada romano do século II, em Mos.',
            'source_url' => $riasBaixas,
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.60685, 'lat' => 42.34591,
            'title' => 'Ponte Sampaio',
            'body' => 'Ponte medieval onde, em 1809, se travou uma batalha contra as tropas napoleónicas.',
            'source_url' => $riasBaixas,
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.64361, 'lat' => 42.43077,
            'title' => 'Igreja da Virxe Peregrina',
            'body' => 'De 1778, em Pontevedra, com planta em forma de vieira.',
            'source_url' => 'https://artsandculture.google.com/story/4wUhX15OTM5fWQ',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.64297, 'lat' => 42.60362,
            'title' => 'Burga de Caldas de Reis',
            'body' => 'Fonte termal, numa vila com tradição de águas desde os romanos.',
            'source_url' => $riasBaixas,
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.66161, 'lat' => 42.73916,
            'title' => 'O Pedrón',
            'body' => 'Ara romana dedicada a Neptuno, na igreja de Santiago de Padrón. A lenda diz que ali foi amarrada a barca do Apóstolo.',
            'source_url' => 'https://blog.turismo.gal/?p=8646',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.54459, 'lat' => 42.88053,
            'title' => 'Catedral de Santiago',
            'body' => 'Começada em 1075 e consagrada em 1211. O Pórtico da Glória é obra do Mestre Mateus.',
            'source_url' => 'https://www.santiagoturismo.com/files/2019/08/portugues.pdf',
        ],
    ],
];
