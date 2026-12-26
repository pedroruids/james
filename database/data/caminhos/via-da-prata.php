<?php

/*
 * Via da Prata, de Sevilha a Santiago de Compostela, a pé (38 etapas) e de bicicleta (16).
 * Traçado do OpenStreetMap; localidades e pontos a ver com coordenadas do OpenStreetMap.
 * Os textos comuns e as funções estão em _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

// Localidades [lon, lat]: o corte faz-se no ponto do traçado mais próximo.
$places = [
    'Sevilha' => [-5.994, 37.38549],
    'Guillena' => [-6.05666, 37.54259],
    'Castilblanco de los Arroyos' => [-5.9861, 37.67536],
    'Almadén de la Plata' => [-6.08105, 37.8718],
    'Monesterio' => [-6.26678, 38.08295],
    'Fuente de Cantos' => [-6.3093, 38.24888],
    'Zafra' => [-6.41831, 38.4263],
    'Villafranca de los Barros' => [-6.33822, 38.56132],
    'Torremejía' => [-6.3763, 38.78969],
    'Mérida' => [-6.34786, 38.91536],
    'Alcuéscar' => [-6.23699, 39.1816],
    'Valdesalor' => [-6.34649, 39.37784],
    'Casar de Cáceres' => [-6.41705, 39.56156],
    'Cañaveral' => [-6.38607, 39.78402],
    'Grimaldo' => [-6.34854, 39.83955],
    'Carcaboso' => [-6.21323, 40.04975],
    'Aldeanueva del Camino' => [-5.92854, 40.25945],
    'La Calzada de Béjar' => [-5.81826, 40.41159],
    'Fuenterroble de Salvatierra' => [-5.7333, 40.56418],
    'San Pedro de Rozados' => [-5.73686, 40.78978],
    'Salamanca' => [-5.66376, 40.9686],
    'El Cubo del Vino' => [-5.7103, 41.256],
    'Zamora' => [-5.74874, 41.50498],
    'Montamarta' => [-5.80528, 41.6473],
    'Granja de Moreruela' => [-5.73877, 41.81034],
    'Tábara' => [-5.9577, 41.82772],
    'Santa Marta de Tera' => [-5.97069, 41.99493],
    'Mombuey' => [-6.32996, 42.02326],
    'Puebla de Sanabria' => [-6.63291, 42.0553],
    'Lubián' => [-6.90543, 42.03517],
    'A Gudiña' => [-7.14035, 42.06055],
    'Laza' => [-7.46207, 42.06095],
    'Xunqueira de Ambía' => [-7.73516, 42.20506],
    'Ourense' => [-7.86412, 42.33665],
    'Cea' => [-7.98662, 42.47356],
    'O Castro (Dozón)' => [-8.04659, 42.57219],
    'Silleda' => [-8.24668, 42.69602],
    'Outeiro' => [-8.41716, 42.7684],
    'Santiago de Compostela' => [-8.54452, 42.87989],
];

return [
    'osm_relations' => [16949978, 16949977, 16949976, 2164353, 2164354],
    'name' => 'Via da Prata',
    'starts_at' => 'Sevilha',
    'ends_at' => 'Santiago de Compostela',
    'summary' => 'De Sevilha a Santiago por Mérida, Cáceres, Salamanca e Zamora, sobre a antiga estrada romana. É o Caminho mais longo daqui, com etapas compridas e pouca gente. A partir de Granja de Moreruela segue pelo Sanabrês.',
    'best_season' => 'Março a maio e outubro',
    'position' => 9,
    'start' => $comum['start']($places, 'Sevilha'),

    'plans' => [
        'foot' => [
            'activity_type' => 'pilgrimage',
            'stages' => $comum['stages']($places, [
                'Guillena',
                'Castilblanco de los Arroyos',
                'Almadén de la Plata',
                'Monesterio',
                'Fuente de Cantos',
                'Zafra',
                'Villafranca de los Barros',
                'Torremejía',
                'Mérida',
                'Alcuéscar',
                'Valdesalor',
                'Casar de Cáceres',
                'Cañaveral',
                'Grimaldo',
                'Carcaboso',
                'Aldeanueva del Camino',
                'La Calzada de Béjar',
                'Fuenterroble de Salvatierra',
                'San Pedro de Rozados',
                'Salamanca',
                'El Cubo del Vino',
                'Zamora',
                'Montamarta',
                'Granja de Moreruela',
                'Tábara',
                'Santa Marta de Tera',
                'Mombuey',
                'Puebla de Sanabria',
                'Lubián',
                'A Gudiña',
                'Laza',
                'Xunqueira de Ambía',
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
                'Castilblanco de los Arroyos',
                'Monesterio',
                'Zafra',
                'Mérida',
                'Valdesalor',
                'Cañaveral',
                'Aldeanueva del Camino',
                'Fuenterroble de Salvatierra',
                'Salamanca',
                'Zamora',
                'Santa Marta de Tera',
                'Puebla de Sanabria',
                'A Gudiña',
                'Xunqueira de Ambía',
                'O Castro (Dozón)',
                'Santiago de Compostela',
            ]),
            'detours' => [
                $comum['detour']('valdesalor'),
                ...$comum['sanabres']['detours'],
            ],
        ],
    ],

    'story' => [
        [
            'title' => 'Uma estrada romana',
            'body' => 'Assenta na estrada romana entre Mérida e Astorga, começada com Augusto e acabada no início do século II.',
            'source_label' => 'Junta de Castela e Leão',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        [
            'title' => 'Não é de prata',
            'body' => 'O nome não vem do metal. A explicação mais aceite é a palavra árabe balata, que quer dizer caminho empedrado.',
            'source_label' => 'Gronze',
            'source_url' => 'https://www.gronze.com/via-plata/informacion',
        ],
        [
            'title' => 'Peregrinos só depois da conquista',
            'body' => 'Os peregrinos usaram-na tarde, sobretudo depois da conquista cristã de Córdova e de Sevilha, no século XIII.',
            'source_label' => 'Junta de Castela e Leão',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
    ],

    'guide' => [
        'foot' => [
            [
                'title' => 'Foge do verão',
                'body' => 'Na Andaluzia e na Estremadura a temperatura passa dos 35 a 40 °C. Evita julho e agosto. Os melhores meses são março, abril, maio e outubro.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/via-plata/informacion',
            ],
            [
                'title' => 'Dias compridos',
                'body' => 'Há etapas com mais de 30 km sem povoações pelo meio. Sai cedo e leva água para o dia inteiro.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/via-plata/informacion',
            ],
            ...$comum['guide']['foot'],
        ],
        'bike' => [
            [
                'title' => 'Foge do verão',
                'body' => 'Na Andaluzia e na Estremadura a temperatura passa dos 35 a 40 °C. Evita julho e agosto. Os melhores meses são março, abril, maio e outubro.',
                'source_label' => 'Gronze',
                'source_url' => 'https://www.gronze.com/via-plata/informacion',
            ],
            ...$comum['guide']['bike'],
        ],
    ],

    'points' => [
        // Avisos
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -6.4170466, 'lat' => 39.5615563,
            'title' => 'Albergue do Embalse de Alcántara fechado',
            'body' => 'O albergue junto à barragem está fechado, sem data para reabrir. São cerca de 33 km até Cañaveral, sem dormida pelo meio.',
            'source_url' => 'https://www.gronze.com/etapa/caceres/embalse-alcantara/al-loro',
        ],
        [
            'kind' => 'alert', 'mode' => 'foot', 'lon' => -6.2132344, 'lat' => 40.0497525,
            'title' => 'Etapa muito comprida',
            'body' => 'São cerca de 40 km até Aldeanueva del Camino, com poucos sítios para parar. Combina uma boleia ou um táxi com o alojamento se quiseres encurtar.',
            'source_url' => 'https://www.gronze.com/via-plata/informacion',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.3714, 'lat' => 39.4737,
            'title' => 'Escadas em Cáceres',
            'body' => 'No centro histórico há cerca de 60 m de escadas. Contorna pelas ruas.',
            'source_url' => 'https://www.openstreetmap.org/relation/16949976',
        ],
        [
            'kind' => 'alert', 'mode' => 'bike', 'lon' => -6.354841, 'lat' => 39.404461, 'confirmed' => false,
            'title' => 'Desvio à saída de Valdesalor',
            'body' => 'O trilho tem um troço difícil. Este plano segue pela N-630 durante cerca de 2 km. Há trânsito: vai pela berma.',
            'source_url' => 'https://www.openstreetmap.org/relation/16949976',
        ],
        ...$comum['sanabres']['alerts'],

        // O que ver, por ordem de passagem.
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -5.9925434, 'lat' => 37.3861814,
            'title' => 'Giralda e catedral de Sevilha',
            'body' => 'O ponto de partida, na antiga capital almóada.',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.3505065, 'lat' => 38.9133759,
            'title' => 'Mérida romana',
            'body' => 'Cidade de veteranos romanos. O conjunto arqueológico é Património Mundial. O Caminho entra pela ponte sobre o Guadiana.',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.3709608, 'lat' => 39.4751904,
            'title' => 'Centro histórico de Cáceres',
            'body' => 'Património Mundial, com muralhas e casas-torre.',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -6.1014553, 'lat' => 40.1666303,
            'title' => 'Arco de Cáparra',
            'body' => 'O Caminho passa junto às ruínas desta cidade romana, longe de qualquer povoação.',
            'source_url' => 'https://www.gronze.com/via-plata/informacion',
        ],
        [
            'kind' => 'highlight', 'category' => 'Monumento', 'lon' => -5.6641288, 'lat' => 40.9649936,
            'title' => 'Centro histórico de Salamanca',
            'body' => 'Património Mundial desde 1988.',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        [
            'kind' => 'highlight', 'category' => 'Igreja / capela', 'lon' => -5.75454, 'lat' => 41.49922,
            'title' => 'Catedral de Zamora',
            'body' => 'Românica, do século XII.',
            'source_url' => 'https://www.turismocastillayleon.com/cm/facm/182912/203395-Gu%C3%ADa_del_Peregrino_de_la_V%C3%ADa_de_la_Plata_ES.pdf',
        ],
        ...$comum['highlights']['sanabres'],
        ...$comum['highlights']['ourense'],
        ...$comum['highlights']['santiago'],
    ],
];
