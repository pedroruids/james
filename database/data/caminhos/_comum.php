<?php

/*
 * O que vários Caminhos partilham: textos do guia, pontos, desvios e as funções
 * que montam as etapas. O "_" no nome impede que se publique como um Caminho.
 */

$detour = function (string $name): array {
    $line = json_decode((string) file_get_contents(__DIR__."/desvios/{$name}.json"), true)['coordinates'];
    [$from, $to] = [$line[0], $line[count($line) - 1]];

    return [
        'from' => ['name' => "Início do desvio {$name}", 'lon' => $from[0], 'lat' => $from[1]],
        'to' => ['name' => "Fim do desvio {$name}", 'lon' => $to[0], 'lat' => $to[1]],
        'line' => $line,
    ];
};

$compostela = 'https://vivecamino.com/la-peregrinacion/la-compostela/';
$albergues = 'https://www.gronze.com/camino-de-santiago/albergues-peregrinos';

$sleepOnFoot = [
    'title' => 'Onde dormir',
    'body' => 'Os albergues públicos não aceitam reservas e, em regra, só deixam ficar uma noite. Os privados aceitam reserva.',
    'source_label' => 'Gronze',
    'source_url' => $albergues,
];
$sleepByBike = [
    'title' => 'Onde dormir',
    'body' => 'Nos albergues públicos, quem vai a pé costuma ter prioridade até às 20h. De bicicleta, é mais seguro reservar num albergue privado e perguntar onde fica a bicicleta.',
    'source_label' => 'Gronze',
    'source_url' => $albergues,
];
$daily = [
    'title' => 'Quantos quilómetros por dia',
    'body' => 'Se é a primeira vez, conta com 15 a 20 km por dia. As etapas mais compridas podem dividir-se no planeador, depois de criares a tua rota.',
    'source_label' => 'Albergues Camino Santiago',
    'source_url' => 'https://www.alberguescaminosantiago.com/consejos/kilometros-dia-camino-santiago/',
];
$whichBike = [
    'title' => 'Que bicicleta levar',
    'body' => 'Este plano segue quase sempre o traçado a pé, com terra e pedra, e por isso pede BTT ou gravel. Os desvios por estrada estão nos avisos. Noutros pontos pode haver escadas: desmonta e segue os sinais. Dá prioridade a quem vai a pé.',
    'source_label' => 'Pilgrim',
    'source_url' => 'https://www.pilgrim.es/planificar/camino-santiago-bicicleta/',
];
$noCompostela = [
    'title' => 'Fisterrana e Muxiana',
    'body' => 'Este Caminho não dá Compostela, porque começa em Santiago. Com a credencial carimbada podes pedir a Fisterrana em Fisterra e a Muxiana em Muxía. Os carimbos do james são uma recordação e não substituem a credencial.',
    'source_label' => 'Gronze',
    'source_url' => 'https://www.gronze.com/santiago-finisterre/informacion',
];

$taboada = [
    'kind' => 'alert', 'mode' => 'bike', 'lon' => -8.2168555, 'lat' => 42.6854783, 'confirmed' => false,
    'title' => 'Desvio em Taboada',
    'body' => 'O troço de calçada antiga, antes de Silleda, é difícil de bicicleta. Este plano segue pela N-525 durante cerca de 3 km. Há trânsito: vai pela berma.',
    'source_url' => 'https://www.openstreetmap.org/relation/2164354',
];

return [
    // Funções para as etapas, a partir da lista de localidades de cada Caminho.
    'start' => fn (array $places, string $name): array => ['name' => $name, 'lon' => $places[$name][0], 'lat' => $places[$name][1]],
    'stages' => fn (array $places, array $names): array => array_map(
        fn (string $name) => ['to' => $name, 'lon' => $places[$name][0], 'lat' => $places[$name][1]],
        $names,
    ),
    'detour' => $detour,

    'guide' => [
        'foot' => [
            [
                'title' => 'Credencial e Compostela',
                'body' => 'Leva a credencial em papel e carimba-a duas vezes por dia no troço final. A pé, a Compostela pede pelo menos os últimos 100 km. Os carimbos do james são uma recordação e não substituem a credencial.',
                'source_label' => 'Vivecamino',
                'source_url' => $compostela,
            ],
            $sleepOnFoot,
            $daily,
        ],
        'bike' => [
            [
                'title' => 'Credencial e Compostela',
                'body' => 'De bicicleta, a Compostela pede pelo menos os últimos 200 km. Leva a credencial em papel e carimba-a duas vezes por dia nesse troço. Os carimbos do james são uma recordação e não a substituem.',
                'source_label' => 'Vivecamino',
                'source_url' => $compostela,
            ],
            $sleepByBike,
            $whichBike,
        ],
        'ingles-bike' => [
            [
                'title' => 'Sem Compostela de bicicleta',
                'body' => 'A Compostela pede 200 km de bicicleta e este Caminho não chega lá. A pé, sim. Podes levar a credencial na mesma, para os carimbos e para os albergues.',
                'source_label' => 'Vivecamino',
                'source_url' => $compostela,
            ],
            $sleepByBike,
            $whichBike,
        ],
        'finisterra-foot' => [$noCompostela, $sleepOnFoot, $daily],
        'finisterra-bike' => [$noCompostela, $sleepByBike, $whichBike],
    ],

    // Troço comum ao Sanabrês, à Via da Prata, ao de Inverno e ao do Interior.
    'taboada' => $taboada,

    // De Granja de Moreruela a Santiago: Sanabrês e fim da Via da Prata.
    'sanabres' => [
        'detours' => [
            $detour('padornelo'),
            $detour('lubian'),
            $detour('laza'),
            $detour('taboada'),
        ],
        'alerts' => [
            [
                'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.7079162, 'lat' => 42.0387632, 'confirmed' => false,
                'title' => 'Desvio no alto do Padornelo',
                'body' => 'O trilho tem pedra e troços fechados pelo mato. Este plano segue pela estrada durante cerca de 3 km.',
                'source_url' => 'https://www.openstreetmap.org/relation/2164353',
            ],
            [
                'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.8863897, 'lat' => 42.0390539, 'confirmed' => false,
                'title' => 'Desvio à saída de Lubián',
                'body' => 'A saída de Lubián é um trilho de pedra. Este plano vai pela estrada.',
                'source_url' => 'https://www.openstreetmap.org/relation/2164353',
            ],
            [
                'kind' => 'alert', 'mode' => 'bike', 'lon' => -7.3101058, 'lat' => 42.0626974, 'confirmed' => false,
                'title' => 'Desvio antes de Laza',
                'body' => 'O traçado tem um troço difícil. Este plano desce por estrada.',
                'source_url' => 'https://www.openstreetmap.org/relation/2164354',
            ],
            [
                'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.9547, 'lat' => 42.0344,
                'title' => 'Portela da Canda',
                'body' => 'A subida à Canda e os quilómetros antes de A Gudiña têm trilho difícil. A alternativa é a N-525, que tem trânsito.',
                'source_url' => 'https://www.openstreetmap.org/relation/2164353',
            ],
            $taboada,
        ],
    ],

    'highlights' => [
        'santiago' => [
            [
                'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.54459, 'lat' => 42.88053,
                'title' => 'Catedral de Santiago',
                'body' => 'Começada em 1075 e consagrada em 1211. O Pórtico da Glória é obra do Mestre Mateus.',
                'source_url' => 'https://www.santiagoturismo.com/files/2019/08/portugues.pdf',
            ],
        ],
        'ourense' => [
            [
                'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -7.8659128, 'lat' => 42.3450245,
                'title' => 'Ponte Romana de Ourense',
                'body' => 'De origem romana. A forma atual é do século XVII.',
                'source_url' => 'https://viajecaminodesantiago.com/camino-sanabres/ourense/',
            ],
            [
                'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -7.8632477, 'lat' => 42.3364454,
                'title' => 'Catedral de Ourense',
                'body' => 'De base românica, perto das nascentes termais das Burgas.',
                'source_url' => 'https://viajecaminodesantiago.com/camino-sanabres/ourense/',
            ],
        ],
        'sanabres' => [
            [
                'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -5.9581206, 'lat' => 41.8267448,
                'title' => 'Igreja de Santa María de Tábara',
                'body' => 'Consagrada em 1132. Do mosteiro que aqui houve saíram três manuscritos iluminados do Beato.',
                'source_url' => 'https://www.turismoenzamora.es/wp-content/uploads/2022/09/camino-Sanabres-2022.pdf',
            ],
            [
                'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -5.9712429, 'lat' => 41.9944702,
                'title' => 'Igreja de Santa Marta de Tera',
                'body' => 'Românica, do início do século XII. Tem uma célebre estátua de Santiago na porta sul.',
                'source_url' => 'https://www.turismoenzamora.es/wp-content/uploads/2022/09/camino-Sanabres-2022.pdf',
            ],
            [
                'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -6.2266384, 'lat' => 42.0058755,
                'title' => 'Santuário da Carballeda',
                'body' => 'Em Rionegro del Puente, terra da confraria dos Falifos, que construiu 29 hospitais.',
                'source_url' => 'https://www.turismoenzamora.es/wp-content/uploads/2022/09/camino-Sanabres-2022.pdf',
            ],
            [
                'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.63385, 'lat' => 42.05516,
                'title' => 'Castelo de Puebla de Sanabria',
                'body' => 'De meados do século XV.',
                'source_url' => 'https://www.turismoenzamora.es/wp-content/uploads/2022/09/camino-Sanabres-2022.pdf',
            ],
        ],
        'central-galiza' => [
            [
                'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -8.60685, 'lat' => 42.34591,
                'title' => 'Ponte Sampaio',
                'body' => 'Ponte medieval onde, em 1809, se travou uma batalha contra as tropas napoleónicas.',
                'source_url' => 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1',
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
                'source_url' => 'https://www.turismoriasbaixas.com/documents/11015/253072/CAMINO_SANTIAGO_ESP_ING_2022_web.pdf/75ee2374-4306-4afb-828f-8a09f83f66a1',
            ],
            [
                'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -8.66161, 'lat' => 42.73916,
                'title' => 'O Pedrón',
                'body' => 'Ara romana dedicada a Neptuno, na igreja de Santiago de Padrón. A lenda diz que ali foi amarrada a barca do Apóstolo.',
                'source_url' => 'https://blog.turismo.gal/?p=8646',
            ],
        ],
        // Do Porto a Padrón, os do Caminho Central.
        'central' => array_values(array_filter(
            (require __DIR__.'/portugues-central.php')['points'],
            fn (array $point) => $point['kind'] === 'highlight' && $point['title'] !== 'Catedral de Santiago',
        )),
    ],
];
