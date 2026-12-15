# james

Plataforma para quem anda de bicicleta (BTT, estrada, gravel), caminha ou faz
os Caminhos de Santiago: procurar trilhos novos, registar os seus e juntar
informação de terreno e pontos de interesse (onde dormir, comer, beber, ver).

## Stack

- **Backend:** Laravel 13 (PHP 8.3+), PostgreSQL 16 + PostGIS
- **Web:** Inertia + React 19 + TypeScript + Tailwind (starter kit oficial, com login, registo, 2FA e passkeys)
- **Mapas:** MapLibre GL (MapTiler no protótipo; depois tiles próprios PMTiles)
- **Mais tarde:** app móvel React Native (Expo), extensão Karoo, app Garmin Connect IQ

## O que já existe (fase 1, base)

- Importação de trilhos **GPX** e **FIT** (Garmin, Wahoo, Karoo), com leitor próprio
  em `app/Tracks/Parsers`. O formato é detetado pelo conteúdo, não pela extensão.
- Estatísticas na importação: distância, subida/descida (com filtro de ruído de 3 m),
  altitude mín./máx., duração e data.
- Geometria guardada em PostGIS (`LineStringZ`, WGS84) com índice espacial; o ficheiro
  original fica guardado e pode ser descarregado.
- Páginas web: explorar trilhos (lista + mapa), ver trilho (mapa, estatísticas,
  perfil de altimetria), carregar trilho, apagar o próprio trilho.
- Trilhos públicos ou privados.
- API JSON pública de leitura (para a app móvel e dispositivos):
    - `GET /api/tracks?bbox=oeste,sul,este,norte&activity=mtb`
    - `GET /api/tracks/{id}`: geometria completa `[lon, lat, altitude]`
    - `GET /api/pois?bbox=...&category=albergue,agua`: GeoJSON
- Modelo de dados para o que vem a seguir:
    - **Rotas** (`itineraries`) com vários tracks: etapas de vários dias e tracks
      opcionais/variantes (`itinerary_tracks.kind`, `day`, `alternative_to_id`).
    - **Feed da rota** (`itinerary_entries`): notas, POIs e fotos.
    - **POIs** com categorias (seed inicial pensado nos Caminhos), origem admin ou
      comunidade e estado de aprovação.

## Arrancar localmente

```bash
docker compose up -d            # PostgreSQL + PostGIS (cria james e james_test)
composer setup                  # instala, cria .env, migra e faz build
php artisan db:seed             # categorias de POI + utilizador de teste
composer dev                    # servidor + vite
```

Utilizador de teste: `test@example.com` / `password`.

Para o mapa "outdoor", põe uma chave do MapTiler em `VITE_MAPTILER_KEY` no `.env`.

## Testes

```bash
php artisan test
```

Os testes usam a base `james_test` em PostgreSQL (o PostGIS é obrigatório).

## Próximos passos

1. Páginas de rotas: criar rota, juntar tracks como etapas ou opcionais, feed.
2. POIs: mapa com camadas por categoria, propostas da comunidade e aprovação.
3. Ficheiros no Wasabi (S3) e deploy no VPS OVH via Ploi.
4. Piloto: Caminho Português Central.
