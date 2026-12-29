<?php

/*
 * O que as Grandes Rotas (GR) partilham: conselhos e funções para escrever
 * os pontos. As etapas montam-se com as funções de _comum.php.
 */

$comum = require __DIR__.'/_comum.php';

$point = fn (string $kind, string $title, array $at, string $body, ?string $source): array => array_filter([
    'kind' => $kind, 'lon' => $at[0], 'lat' => $at[1], 'title' => $title, 'body' => $body, 'source_url' => $source,
], fn ($value) => $value !== null);

$sleep = [
    'title' => 'Onde dormir',
    'body' => 'Aqui não há albergues de peregrinos e algumas terras do fim das etapas têm poucas camas ou nenhuma. Vê os sítios de cada etapa, reserva antes de partir e, se for preciso, combina transporte até à terra mais próxima.',
];

return [
    'start' => $comum['start'],
    'stages' => $comum['stages'],

    // $see('Castelo', [lon, lat], 'Monumento', 'Texto.', 'https://…')
    'see' => fn (string $title, array $at, string $category, string $body, ?string $source = null): array => [
        ...$point('highlight', $title, $at, $body, $source), 'category' => $category,
    ],
    // Aviso para os dois modos, ou só para um. Sem data ou confirmação: 'confirmed' => false em $more.
    'alert' => fn (string $title, array $at, string $body, ?string $source = null, array $more = []): array => [
        ...$point('alert', $title, $at, $body, $source), ...$more,
    ],

    'sleep' => $sleep,
    'marks' => [
        'title' => 'Seguir as marcas',
        'body' => 'As Grandes Rotas seguem-se por marcas pintadas a vermelho e branco. Há troços em que as marcas desaparecem ou o percurso mudou: leva o GPX no telemóvel ou no relógio e, em caso de dúvida, vale a sinalização no terreno.',
    ],
    'bike' => [
        'title' => 'Que bicicleta levar',
        'body' => 'Este plano segue o traçado sinalizado, com terra, pedra e subidas fortes, e pede uma BTT. Pode haver partes para fazer a pé, com a bicicleta à mão. Dá prioridade a quem vai a pé.',
    ],
];
