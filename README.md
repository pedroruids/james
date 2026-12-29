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

- Importação do arquivo da conta do **Strava** (`/tracks/importar/strava`), com os trilhos privados.
- Importação de trilhos **GPX**, **TCX** e **FIT** (Garmin, Wahoo, Karoo), com leitor próprio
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

## Editor de trilhos

Em `/tracks/editor` (ou a partir do planeador da rota, com `?rota={slug}&tipo=stage|optional`):

- **Reutilizar troço**: clicar num trilho existente onde o troço começa e onde acaba
  (pode ser no sentido contrário). O servidor corta a linha com `ST_LineLocatePoint` +
  `ST_LineSubstring` (`App\Tracks\Editor\TrackSlicer`), mantendo a altitude.
- **Desenhar**: pontos clicados no mapa. Com "Seguir caminhos" (precisa do BRouter,
  ver abaixo) cada clique liga ao anterior pelos caminhos e estradas do OpenStreetMap,
  com perfil a pé, bicicleta, BTT ou estrada. Sem BRouter, liga em linha reta.
- **Altitude**: ao guardar, os pontos desenhados recebem a altitude do Copernicus
  DEM GLO-30 (30 m), lido dos GeoTIFF públicos no S3 (`App\Terrain\CopernicusDem`).
  As retas ganham pontos a cada 25 m para o perfil acompanhar o relevo. Só se
  descarregam os mosaicos necessários (cache em `storage/app/private/dem`).
  `DEM_ENABLED=false` desliga (fica a interpolação entre troços reutilizados).
- Ao guardar, `TrackComposer` refaz a linha no servidor, escreve um GPX e cria o
  trilho com os seus troços em `track_segments` (origem e frações da linha original).
  A página do trilho dá crédito aos trilhos e autores de origem.
- Só se podem reutilizar trilhos públicos ou do próprio utilizador.

## POIs da comunidade

- `/pois` ("À minha volta"): mapa com camadas por grupo (dormir, comer e beber, ver,
  serviços) e filtro por categoria. `?lat=&lon=` centra o mapa num ponto.
- `/pois/propor`: qualquer utilizador propõe um POI (fica `pending`); um admin cria-o já aprovado.
  Os pendentes só são visíveis para quem os propôs e para os admins.
- `/admin/pois`: fila de moderação (aprovar/rejeitar com nota), com aviso de possíveis
  duplicados (mesma categoria a menos de 75 m).
- Avaliações (1 a 5 estrelas + comentário) em POIs aprovados e em rotas, uma por
  utilizador (tabela `ratings`, polimórfica). Não se avalia o que é seu.
- Donos dos sítios: na ficha de um POI aprovado, "Pedir para gerir esta ficha". O admin aprova em
  `/admin/pois` (secção "Pedidos para gerir fichas"); o dono passa a editar nome, descrição, horário,
  morada, telefone e site. A importação do OSM deixa de mexer nessas fichas.
- Dar ou tirar permissões de admin: `php artisan james:admin email@exemplo.pt [--remove]`.

### BRouter (encaixe nos caminhos)

O BRouter corre à parte (Java). Em desenvolvimento ou no servidor (confirma os passos no README do BRouter):

```bash
git clone https://github.com/abrensch/brouter.git && cd brouter
./gradlew clean build fatJar
mkdir -p segments4 && cd segments4
# Portugal continental: W10_N35 e W10_N40 (5×5 graus cada)
curl -O https://brouter.de/brouter/segments4/W10_N35.rd5
curl -O https://brouter.de/brouter/segments4/W10_N40.rd5
cd .. && ./misc/scripts/standalone/server.sh   # escuta em 17777
```

No `.env`: `BROUTER_URL=http://127.0.0.1:17777`. Sem esta variável a opção fica desligada.

## Meteorologia

- Previsão, vento e tempo habitual: [Open-Meteo](https://open-meteo.com/) (CC BY 4.0, grátis só para uso não comercial).
- Avisos: [IPMA](https://api.ipma.pt/) (sem fins lucrativos, com a fonte) e [AEMET](https://www.aemet.es/) (com a fonte).
- Limites dos municípios (`database/data/municipios.jsonl.gz`): CAOP 2020, Direção-Geral do Território (CC BY 4.0), simplificada.
- Com o `schedule:run` a correr não é preciso mais nada: `james:avisos-tempo` lê os avisos de meia em meia hora,
  `james:tempo-vespera` avisa ao fim do dia e `james:clima` calcula o tempo habitual dos Caminhos e GR em algumas noites.

## Caminhos de Santiago e Grandes Rotas

A secção `/caminhos` ("Caminhos e GR" no menu) mostra os percursos mantidos pela equipa, em dois grupos
(`caminhos.kind`): 13 Caminhos de Santiago e 7 Grandes Rotas (GR11, GR13, GR15, GR22, GR33, GR45 e GR50),
cada um com um plano de etapas a pé e outro de bicicleta (a GR50 só a pé). Há um ficheiro por percurso em
`database/data/caminhos/{nome}.php`:

```bash
php artisan james:caminho portugues-central              # traçado, etapas, textos e pontos
php artisan james:caminho portugues-central --conteudo   # só textos e pontos
```

O comando lê o ficheiro do Caminho, vai buscar as relações (`osm_relations`) à API do OSM (ou a
`--pasta=` com os XML já descarregados, `{número}.xml`), liga as vias numa rede, tira dela o
percurso entre as localidades de cada plano, troca os troços com desvio de bicicleta, corta as
etapas e junta a altitude do Copernicus DEM. Os textos, avisos e desvios que vários Caminhos
partilham estão em `_comum.php`, os das Grandes Rotas em `_gr.php`; os que faltam publicar, em `em-preparacao.php`. As
rotas ficam na conta do james. Repetir o comando refaz as etapas sem mexer nas rotas que os
utilizadores já copiaram.

Depois, os POIs reais à volta do traçado (albergues, alojamento, restaurantes, cafés, fontes,
igrejas, monumentos, farmácias, multibanco...):

```bash
php artisan james:pois-osm caminho-portugues-central-a-pe [--distancia=300] [--fonte=overpass|api]
```

Ficam aprovados, com origem `osm` e `source_ref` (`osm:node/123`) para reimportar sem duplicar.
Uma ficha que passe a ser gerida por alguém (origem diferente de `osm`) já não é tocada.
No servidor, `deploy/caminhos.sh` publica os Caminhos novos e carrega estes POIs em segundo plano,
a seguir a cada deploy, e escreve em `~/caminhos.log`.
`--fonte=api` usa a API principal do OSM em mosaicos de 0,05° (mais lento; só quando o Overpass
não está acessível).

Um hostel só conta como albergue de peregrinos se o disser (no nome: albergue, peregrinos,
pelegrins, pilgrims; ou etiquetas `pilgrimage=yes`, `hostel=pilgrim`); os outros ficam como
alojamento. Os albergues de peregrinos e os postos de informação do peregrino ficam marcados
como "Carimba a credencial" (`pois.stamps`), tal como qualquer sítio com `stamp=yes`. O dono da
ficha pode ligar ou desligar o carimbo, e o filtro "Carimbo da credencial" mostra todos.

### Fazer este Caminho

Em cada Caminho, "Fazer este Caminho" ("Fazer esta rota" nas GR) escolhe onde começar e acabar (terra do plano, ponto do mapa ou
uma morada fora do Caminho), os dias e a data de partida, e cria uma cópia privada. Quem parte de fora do
Caminho precisa do BRouter para ter a ligação até ao traçado; sem ele, a rota começa no ponto de entrada.

O fim pode ser noutro Caminho que comece onde este acaba (de Santiago até Finisterra). Numa rota já feita,
"Adicionar etapas" continua-a, ou começa-a antes, por um Caminho que passe na ponta; "Remover etapa" tira um dia.

Em `/rotas/{slug}/plano` marca-se, dia a dia, onde dormir, comer e visitar, com sítios do james ou próprios.
Só o dono e os convidados o veem. As reservas fazem-se fora do james: o lembrete aparece em `/avisos` e no
ficheiro `.ics` para o calendário. Os avisos saem de `james:lembretes`, agendado de hora a hora, e por isso
o servidor precisa deste cron, no utilizador do site:

```
* * * * * php /caminho/do/site/artisan schedule:run
```

## App móvel

A app para iOS e Android (React Native, Expo e MapLibre) está em [`mobile/`](mobile/README.md)
e usa a API em `/api` com tokens do Sanctum (`POST /api/auth/token`).

## Próximos passos

1. Ficheiros no Wasabi (S3) e deploy no VPS OVH via Ploi.
2. Servidor BRouter para o "Seguir caminhos" do editor.
