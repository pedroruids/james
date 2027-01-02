# james: notas para agentes

- Fala com o Pedro em português (PT). Código e nomes em inglês; textos da interface em português.
- PostgreSQL + PostGIS é obrigatório (também nos testes: base `james_test`). Não usar SQLite.
- Geometrias: `tracks.geom` é `geometry(LineStringZ, 4326)`; POIs em `geometry(Point, 4326)`.
  Nunca serializar a coluna diretamente: usar os scopes `withGeoJson()` / `withCoordinates()`.
- "Rota" no produto = model `Itinerary` (evita confusão com `Route` do Laravel). URLs em português (`/rotas`, `/rotas/{slug}/planear`).
  Tracks da rota em `ItineraryTrack` (`kind` stage|optional); depois de mexer na ordem/tipo chamar `renumber()`.
  Props das páginas e da API saem de `App\Itineraries\ItineraryPresenter`.
- Nomes na interface: trilho, rota, sítio (nunca "track", "POI" ou "ponto de interesse") e Início. O que se cria fica privado até a pessoa partilhar.
- Menu (`lib/navigation.ts`): Início, Explorar, Caminhos e GR, Os meus, e o botão Criar (`/criar`). Computador em `app-sidebar.tsx`, telemóvel em `mobile-tabs.tsx` (barra fixa em
  baixo: páginas à altura do ecrã têm de a descontar). Sem conta não há menu lateral: `guest-header.tsx`. Não juntar entradas ao menu; páginas novas entram numa destas.
- Início (`/dashboard`): `App\Itineraries\NextRoute` escolhe a próxima rota e o que lhe falta. Primeira visita, sem conta: `/` (`HomeController`, `pages/welcome.tsx`).
- Explorar (`/explorar`, `ExploreController`): uma pesquisa para Caminhos, rotas, trilhos e sítios; cada Caminho aparece uma vez (`TrackFilters::withoutCaminhos()`).
  Separadores em `components/explore-tabs.tsx`; `App\Tracks\TrackStarts` dá os ícones do mapa.
- Página de uma rota: um cabeçalho (`components/route-header.tsx`, dados em `App\Itineraries\RouteHeader`) e separadores Percurso, Dormir e comer (`/plano`), Feed (`?ver=feed`) e
  Pessoas (`?ver=pessoas`, `&comecar=1` abre "Comecei a rota", `&terminar=1` abre "Terminar a rota"); endereços em `lib/route-tabs.ts`. Um só botão em destaque, conforme a fase (enviar, começar, publicar); o resto vai em "Mais opções".
- Editor de trilhos em `app/Tracks/Editor` (TrackSlicer corta troços, TrackComposer junta e grava GPX).
  Os troços ficam em `track_segments` (drawn|reused, `source_track_id`, frações): mantém o crédito ao autor de origem.
- Explorar trilhos (`/tracks`): o mapa tem um ícone no início de cada trilho filtrado (`starts`, `hooks/use-start-pins.ts`) e só desenha as linhas dos escolhidos.
  Filtros do endereço em `App\Tracks\TrackFilters` (nome, zona, atividade, distância, subida, os meus, sem etapas dos Caminhos).
  Ícone e cor de cada atividade em `lib/activity-icons.ts` (mapa e `components/activity-mark.tsx`). A escolha está em `lib/track-selection.ts` (sessão do browser,
  mantém-se entre páginas, filtros e login). "Criar rota" abre `/rotas/criar?trilhos=1,2`, e `ItineraryController::store` recebe `tracks[]`, um por dia, pela ordem.
- Os meus trilhos e rotas (`/os-meus`, `?ver=rotas`, `MyLibraryController`, `pages/my-library.tsx`): os trilhos da pessoa, as rotas dela e as partilhadas com ela, com GPX da rota
  e de cada dia. `tracks.gpx` (`/tracks/{id}/gpx`) dá sempre GPX (converte FIT e TCX); `tracks.download` dá o ficheiro original.
- Design de referência (cores, letras): verde `forest` #1E4634, amarelo `caminho` #F2B705, laranja `variant` #B4501C; Inter + Space Grotesk (`font-display`).
- Logo (Curvas de nível): símbolo em `components/app-logo-icon.tsx`, símbolo + nome em `app-logo.tsx`; cume `variant` em fundo claro e `caminho` em fundo escuro.
  `public/favicon.*` usa menos linhas para se ler a 16 px.
- Dividir um trilho grande (`/tracks/{id}/dividir`, `TrackSplitController`): `App\Itineraries\StagePlanner` sugere os fins de etapa (mesmo esforço por dia,
  `TravelMode::minutes()` = `estimateTimes` no frontend; mudar um obriga a mudar o outro) e encosta-os a sítios para dormir; `TrackSplitter` cria a rota, um trilho por dia.
  Os cortes vão em metros; `App\Tracks\TrackProfile` converte para as frações (em graus) do `ST_LineSubstring`. Trilhos de rotas: visibilidade com `ItineraryVisibility::forTracks()`.
- Ajustar as etapas de uma rota (`/rotas/{slug}/etapas`, `ItineraryStagesController`): `RouteLine` junta as etapas numa linha só, `StageAdjuster` guarda
  (etapas iguais ficam com o mesmo trilho; notas e variantes passam para a etapa certa). A página e a de dividir usam `components/stage-editor.tsx`;
  `balanceCuts` em `lib/stage-split.ts` segue as regras do `StagePlanner::cuts()`.
- Bicicleta elétrica: `itineraries.battery_wh` + `battery_assist` (`App\Itineraries\Ebike` valida, guarda e lembra a última). O gasto (por km e por metro de subida) e os limites dos
  avisos estão só em `lib/ebike.ts`; mostram-se ao dividir, ao ajustar, em "Fazer este Caminho" (`components/ebike-fields.tsx`) e nos dias da rota (`battery-badge.tsx`, só com `viewPlan`).
- Adicionar e remover etapas (`/rotas/{slug}/etapas/adicionar`, `ItineraryExtensionController`): `RouteExtender` vê que planos oficiais do mesmo modo passam a menos de 1 km
  da ponta da rota e encadeia Caminhos (Santiago para Finisterra). Uma ponta a meio de uma etapa passa a ser essa etapa inteira, se ninguém lá dorme. `beyond()` dá os destinos
  depois do fim de um Caminho a "Fazer este Caminho". Frontend: `components/route-stages.tsx`; `LegsMap` com `preview` mostra um sítio antes de o escolher.
- Plano dos dias (`/rotas/{slug}/plano`, `ItineraryPlanController`, `App\Itineraries\DayPlan`): paragens em `itinerary_stops` (`StopKind` sleep|eat|visit, com ou sem POI,
  `booking` todo|done, `remind_on`). Só o dono e os convidados as veem (`viewPlan`), por isso não vão em `ItineraryPresenter::full()`. Quem mexer nas etapas chama
  `StopPlacer::place()`. Lembretes: `james:lembretes` (agendado de hora a hora; precisa do cron `schedule:run`) e `.ics` (`PlanCalendar`).
- POIs nas páginas do trilho e da rota (`components/places-panel.tsx`, estado partilhado com o mapa em `hooks/use-place-finder.ts`, pontos em `hooks/use-place-dots.ts`):
  no trilho ficam em `track_places` (uma lista por pessoa, só ela a vê; `App\Tracks\TrackPlaces`), na rota são as paragens do plano. Quem mete um trilho numa rota chama
  `TrackPlaces::copyTo()`. Sugestões: `App\Pois\NearbyPlaces`; o que falta vem do OSM a pedido (`TrackSurroundings`, uma vez por trilho em `tracks.pois_searched_at`; sem resposta, repete `james:pois-trilhos`, agendado).
- Enviar para o dispositivo (`components/send-to-device.tsx`, passos de cada marca em `lib/devices.ts`): `CourseController` serve `/tracks/{id}/percurso.{gpx|fit}`
  e `/rotas/{slug}/tracks/{leg}/percurso.{gpx|fit}` (`App\Courses`: `Course` prende os sítios à linha, `FitCourseWriter` escreve o FIT). Os sítios (`CoursePlaces`) são as
  paragens do plano, só para quem tem `viewPlan`, e os POIs do feed; num trilho solto, os `track_places` de quem pede. Links do Google Maps: `App\Pois\MapLink`; o `ftid` não dá o local, não o usar para isso.
- Leitores GPX/FIT em `app/Tracks/Parsers`, sem dependências externas. Testes em `tests/Unit/Tracks`;
  `tests/Support/FitFileBuilder.php` gera ficheiros FIT para testes.
- As helpers de rotas do frontend (`resources/js/routes`, `resources/js/actions`) são geradas pelo Wayfinder no build.
- O worker do MapLibre é indicado com `setWorkerUrl` em `lib/map-style.ts`. O MapLibre põe `position: relative`
  no contentor: posiciona um div à volta, não o contentor do mapa.
- POIs: `status` pending|approved|rejected; usar `Poi::visibleTo($user)` e `PoiPolicy`. Moderação com `$poi->review()`
  e gate `moderate` (`users.is_admin`, comando `james:admin`). Avaliações via trait `HasRatings` (morph map `poi`, `itinerary`).
- Altitude: `App\Terrain\ElevationProvider` (Copernicus DEM; `NullElevationProvider` nos testes, `DEM_ENABLED=false`).
  Encaixe: `App\Routing\BRouter` (`BROUTER_URL`; sem ele o editor desenha em reta). Testes com `Http::fake` e `tests/Support/GeoTiffBuilder.php`.
- Caminhos de Santiago (secção `/caminhos`, `CaminhoController`, `App\Itineraries\CaminhoPresenter`): `Caminho` tem textos (`story`, `guide` por modo) e
  `caminho_points` (highlight|alert, com modo opcional); cada plano oficial é uma `Itinerary` com `caminho_id` + `mode` (`TravelMode` foot|bike), da conta do james.
  Os planos oficiais não entram nas listas de rotas (`withoutOfficial()`). "Fazer este Caminho" ("Fazer esta rota" nas GR) = `PlanCopier` com um `PlanSpan` (de onde a onde em metros do plano,
  e a ligação de quem parte de fora, por BRouter): cópia privada com `source_itinerary_id`; as etapas inteiras usam os mesmos trilhos, as cortadas ganham trilhos novos.
  Tudo vem de `database/data/caminhos/{slug}.php` via `php artisan james:caminho {slug}` (`CaminhoImporter`; `--conteudo` só textos e pontos). Não editar na base.
  O traçado sai de uma ou mais relações do OSM por `App\Osm\OsmRouteGraph` (caminho mais curto entre localidades). Textos e desvios partilhados em `_comum.php`.
  No servidor, os Caminhos novos e os POIs à volta entram em segundo plano por `deploy/caminhos.sh` (juntar lá o slug, por ordem).
  Grandes Rotas (GR): mesmas páginas e tabela, `caminhos.kind` = `gr` (`CaminhoKind`), ficheiros `gr{número}-….php` com os textos comuns em `_gr.php`. Aparecem no segundo
  grupo de `/caminhos`, sem credencial, carimbos nem Compostela, e no texto diz-se "percurso" em vez de "Caminho" (`lib/caminhos.ts`). Pode haver só um modo (GR50, a pé).
  Escrever o número da GR só para identificar: a marca e os símbolos são da FCMP. Não usar os GPX dos promotores, só o OpenStreetMap.
  Desvios de bicicleta em `database/data/caminhos/desvios`. Os por publicar estão em `em-preparacao.php`.
- POIs do OSM: `php artisan james:pois-osm {rota}` (`App\Osm\OsmPoiSource`, `App\Pois\OsmPoiMapper`/`OsmPoiImporter`; origem `osm`, `source_ref`).
  O Overpass falha muitas vezes: cada etapa recebida fica em `storage/app/private/osm-overpass` e a tentativa seguinte só pede as que faltam.
  Servidores em `services.osm.overpass_urls` (private.coffee primeiro; o overpass-api.de desaconselha o uso por aplicações).
  Albergue = hostel/guest_house com sinal de peregrinos (`OsmPoiMapper::forPilgrims`); `pois.stamps` = carimba a credencial.
- Donos de POIs: `pois.owner_id` + `poi_claims` (pedido → `PoiClaim::review()` pelo admin); `PoiPolicy::update/claim`.
- Partilha de rotas: `itineraries.visibility` public|unlisted|private (`ItineraryVisibility`; unlisted abre com `?chave=share_token`,
  lembrado na sessão por `ShareLinkAccess`), `feed_visibility` route|members. Convidados em `itinerary_members`: quem acompanha (viewer, ou editor se também escreve) e quem faz a rota (companion)
  e links `itinerary_invites` (`/convite/{token}`). Permissões em `ItineraryPolicy` (`view`, `viewFeed`, `post`, `update`).
- Começar uma rota (`ItineraryStartController`, `FeedActions::start()`): entrada `start` no feed com `started_at`, uma por pessoa e rota; apagá-la anula o início. Só o dono e os
  companheiros começam (`start`), e só o dono e os convidados veem, mesmo em rotas públicas: quem listar entradas usa `ItineraryEntry::seenBy($user)`. "Quem faz a rota" =
  `ItineraryPresenter::crew()` e `components/route-crew.tsx`. Na API estas entradas vão com `type` note (`forApp()`), porque a app já instalada não conhece `start`.
- Terminar uma rota (`ItineraryEndController`, `FeedActions::end()`), no último dia ou antes: entrada `end` com `ended_at` e o motivo em `body`, com as mesmas regras do início
  (`ItineraryEntry::INSIDER_TYPES`); só fecha a de quem o diz. Não apaga nada; apagar a entrada é continuar a rota, e apagar o início apaga o fim. Quem procura rotas por fazer usa
  `Itinerary::notEndedBy($user)`; os lembretes param quando o dono termina. Na API a entrada vai como note e o aviso `end` como entry, com `ended_at`.
- Feed: página `/feed` (`FeedController`, consultas em `App\Itineraries\RoutesFeed`: mine|shared|public). Comentários e gostos
  em `itinerary_entry_comments`/`itinerary_entry_likes` (`FeedInteractionController`, gate `interact` = vê o feed).
- Avisos: notificações Laravel na base (`App\Notifications\FeedActivity`: entry|comment|invite|companion|joined|start|end), decididas em
  `App\Itineraries\FeedNotifier` (quem fez a ação nunca é avisado). Página `/avisos`; prop partilhada `unreadNotifications`.
- Meteorologia (`app/Weather`): `DayForecast` dá o tempo de um dia (hora a hora no sítio por onde se passa, avisos, vento para bicicleta) e `RouteWeather` o de cada dia de uma rota (datas em
  `StageDates`). As páginas pedem-no à parte (`tracks.weather`, `itineraries.weather`, `hooks/use-weather.ts`), nunca nas props. Só `OpenMeteo` fala com o Open-Meteo: guarda as respostas, conta o
  limite diário, para 5 minutos depois de uma falha e só manda coordenadas arredondadas a 0,05 graus. Avisos oficiais em `weather_warnings` (`OfficialWarnings`: IPMA por distrito, risco de incêndio
  por município e AEMET por polígono, com `municipalities`; os marítimos ficam de fora); sem aviso oficial valem os limites do `DayForecast`. Comandos agendados: `james:avisos-tempo`, `james:tempo-vespera`
  (aviso `weather` na véspera, uma vez por dia; na API vai como `entry` com `alerts`) e `james:clima` ("Quando ir" nos Caminhos, aos poucos de noite). Na app, `POST /api/weather/rain` (`RainAhead`,
  `mobile/src/lib/rain.ts`); o tempo de cada dia vem de `GET /api/tracks/{id}/weather` e `/api/itineraries/{slug}/weather`
  (`mobile/src/components/weather.tsx`, textos e ícones em `lib/weather.ts`, iguais aos do site). Mostrar sempre a fonte. O Open-Meteo grátis e o IPMA são só para uso sem fins lucrativos. Testes com `tests/Support/FakeWeather.php`.
- Carimbos (o "gosto" do james): tabela `seals` polimórfica (morph map `entry`, `comment`, `itinerary`, `track`), trait `HasSeals`
  (`withSeals($user)`, `toggleSeal`, `sealSummary`), `SealController` e ability `seal` nas policies (não se carimba o que é seu).
  Aviso `App\Notifications\SealReceived` (kind `seal`). Frontend: `components/seal-button.tsx`. Não confundir com `pois.stamps`.
- Importar do Strava (`/tracks/importar/strava`, `StravaImportController`): o zip da conta abre-se no browser (`lib/zip.ts`, `lib/strava-archive.ts`)
  e cada atividade vai num pedido. Entram privadas e fora do feed; `TrackController::update` cria a entrada quando são publicadas.
  `client_ref` = uuid5 do endereço da atividade, para não duplicar. Não usar a API do Strava para mostrar dados a outros utilizadores.
- API (`routes/api.php`): leitura pública com token opcional (`UseSanctumGuard`), o resto `auth:sanctum` + `verified`. Entrar em
  `Api\AuthController` (2FA com `code`). Comentar e carimbar passam por `App\Itineraries\FeedActions`, no site e na app.
  `tracks.client_ref` (uuid da gravação) evita trilhos duplicados quando a app reenvia.
- O que se fez num dia da rota: `itinerary_recordings` liga um trilho da pessoa a um dia (`App\Itineraries\RouteRecordings`: `link`, `done`, `matches` sugere o dia pelo traçado).
  Na API entra com `itinerary` + `leg_id` em `POST /api/tracks` ou com `PUT /api/tracks/{id}/itinerary`. `App\Itineraries\RouteToday` dá o dia que a app mostra em Início
  (o do site é `NextRoute`). Publicar passa por `FeedActions::post()` e juntar paragens por `DayPlan::add()`, no site e na app; `client_ref` evita publicações repetidas.
- App móvel em `mobile/` (Expo Router, MapLibre; ver `mobile/README.md`). Ecrãs em `src/app`, cálculo do co-piloto em `src/lib/copilot.ts`
  (puro, com testes), gravação em `src/recording` (`recorder.ts` é a única fonte de estado). Barra de baixo em `src/lib/tabs.ts`.
  Os ficheiros `*.web.*` só servem para ver a app no browser. Mudar um presenter da API obriga a rever `mobile/src/lib/types.ts`.
