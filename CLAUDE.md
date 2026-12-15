# james: notas para agentes

- Fala com o Pedro em português (PT). Código e nomes em inglês; textos da interface em português.
- PostgreSQL + PostGIS é obrigatório (também nos testes: base `james_test`). Não usar SQLite.
- Geometrias: `tracks.geom` é `geometry(LineStringZ, 4326)`; POIs em `geometry(Point, 4326)`.
  Nunca serializar a coluna diretamente: usar os scopes `withGeoJson()` / `withCoordinates()`.
- "Rota" no produto = model `Itinerary` (evita confusão com `Route` do Laravel).
- Leitores GPX/FIT em `app/Tracks/Parsers`, sem dependências externas. Testes em `tests/Unit/Tracks`;
  `tests/Support/FitFileBuilder.php` gera ficheiros FIT para testes.
- As helpers de rotas do frontend (`resources/js/routes`, `resources/js/actions`) são geradas pelo Wayfinder no build.
- O worker do MapLibre tem de ser indicado com `setWorkerUrl` (ver `components/track-map.tsx`).
