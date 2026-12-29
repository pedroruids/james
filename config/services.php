<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Modelo de terreno (altitude dos pontos desenhados no editor).
    'dem' => [
        'enabled' => (bool) env('DEM_ENABLED', true),
        'url' => env('DEM_URL', 'https://copernicus-dem-30m.s3.amazonaws.com'),
    ],

    // OpenStreetMap: traçados dos Caminhos e POIs à volta deles.
    'osm' => [
        // Por ordem, separados por vírgulas. O overpass-api.de pede que as aplicações não o usem
        // como fonte regular: fica só para quando o primeiro falha.
        'overpass_urls' => explode(',', (string) env('OSM_OVERPASS_URL', 'https://overpass.private.coffee/api/interpreter,https://overpass-api.de/api/interpreter')),
        'api_url' => env('OSM_API_URL', 'https://api.openstreetmap.org/api/0.6'),
    ],

    // Encaixe nos caminhos (BRouter self-hosted). Sem URL, o editor desenha em linha reta.
    'brouter' => [
        'url' => env('BROUTER_URL'),
        'timeout' => (int) env('BROUTER_TIMEOUT', 20),
    ],

    // Previsão e tempo habitual. O plano grátis é só para uso não comercial, até 10 000 pedidos
    // por dia (cada ponto conta); com chave (`OPEN_METEO_KEY`) os endereços são customer-*.
    'open_meteo' => [
        'forecast_url' => env('OPEN_METEO_URL', 'https://api.open-meteo.com/v1/forecast'),
        'archive_url' => env('OPEN_METEO_ARCHIVE_URL', 'https://archive-api.open-meteo.com/v1/archive'),
        'key' => env('OPEN_METEO_KEY') ?: null,
        'daily_limit' => (int) env('OPEN_METEO_DAILY_LIMIT', 9000),
    ],

    // Avisos oficiais: IPMA (só sem fins lucrativos, com a fonte) e AEMET (com a fonte).
    'weather_warnings' => [
        'ipma_url' => env('IPMA_URL', 'https://api.ipma.pt'),
        'aemet_url' => env('AEMET_URL', 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/rss/CAP_AFAE_ATOM.xml'),
    ],

];
