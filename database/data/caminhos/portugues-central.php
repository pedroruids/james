<?php

/*
 * Piloto: Caminho Português Central, do Porto a Santiago, em 11 etapas.
 * O traçado vem da relação 12786090 do OpenStreetMap ("Caminho Português de
 * Santiago", que começa em Coimbra); cortamos no Porto e dividimos pelas
 * localidades habituais de fim de etapa. Os pontos são aproximados: o corte
 * faz-se no ponto do traçado mais próximo.
 */

return [
    'osm_relation' => 12786090,
    'name' => 'Caminho Português Central',
    'description' => 'Do Porto a Santiago de Compostela pelo Caminho Português Central: Barcelos, Ponte de Lima, Valença/Tui, Pontevedra e Padrón. Traçado do OpenStreetMap (© contribuidores do OpenStreetMap, ODbL).',
    'activity_type' => 'pilgrimage',
    'start' => ['name' => 'Porto (Sé)', 'lon' => -8.6111, 'lat' => 41.1429],
    'stages' => [
        ['to' => 'Vilarinho', 'lon' => -8.6730, 'lat' => 41.3150],
        ['to' => 'Barcelos', 'lon' => -8.6189, 'lat' => 41.5312],
        ['to' => 'Ponte de Lima', 'lon' => -8.5836, 'lat' => 41.7672],
        ['to' => 'Rubiães', 'lon' => -8.6197, 'lat' => 41.8888],
        ['to' => 'Tui', 'lon' => -8.6441, 'lat' => 42.0470],
        ['to' => 'O Porriño', 'lon' => -8.6201, 'lat' => 42.1614],
        ['to' => 'Redondela', 'lon' => -8.6096, 'lat' => 42.2837],
        ['to' => 'Pontevedra', 'lon' => -8.6448, 'lat' => 42.4316],
        ['to' => 'Caldas de Reis', 'lon' => -8.6427, 'lat' => 42.6045],
        ['to' => 'Padrón', 'lon' => -8.6596, 'lat' => 42.7384],
        ['to' => 'Santiago de Compostela', 'lon' => -8.5446, 'lat' => 42.8806],
    ],
];
