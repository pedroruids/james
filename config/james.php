<?php

return [
    // Disco onde ficam os ficheiros GPX/FIT originais. Em produção: wasabi (S3).
    'tracks_disk' => env('JAMES_TRACKS_DISK', 'local'),

    // Tamanho máximo de upload de um trilho, em KB.
    'max_upload_kb' => (int) env('JAMES_MAX_UPLOAD_KB', 20480),
];
