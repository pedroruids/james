<?php

return [
    // Disco onde ficam os ficheiros GPX/FIT originais. Em produção: wasabi (S3).
    'tracks_disk' => env('JAMES_TRACKS_DISK', 'local'),

    // Disco das fotos do feed das rotas.
    'photos_disk' => env('JAMES_PHOTOS_DISK', env('JAMES_TRACKS_DISK', 'local')),

    // Distância (m) a que um POI conta como estando "à volta" de uma etapa.
    'poi_corridor_m' => (int) env('JAMES_POI_CORRIDOR_M', 500),

    // Tamanho máximo de upload de um trilho, em KB.
    'max_upload_kb' => (int) env('JAMES_MAX_UPLOAD_KB', 20480),
];
