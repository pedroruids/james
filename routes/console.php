<?php

use App\Itineraries\BookingReminders;
use App\Itineraries\CaminhoImporter;
use App\Models\Itinerary;
use App\Models\User;
use App\Osm\OsmPoiSource;
use App\Osm\OsmRoute;
use App\Pois\OsmPoiImporter;
use App\Pois\TrackSurroundings;
use App\Weather\Climates;
use App\Weather\EveningBefore;
use App\Weather\OfficialWarnings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('james:admin {email} {--remove : Tirar o acesso de admin}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if (! $user) {
        $this->error("Não existe nenhum utilizador com o email {$email}.");

        return 1;
    }

    $user->forceFill(['is_admin' => ! $this->option('remove')])->save();
    $this->info($user->is_admin ? "{$user->name} é agora admin." : "{$user->name} deixou de ser admin.");

    return 0;
})->purpose('Dá (ou tira) a um utilizador o acesso de admin: moderar POIs da comunidade');

Artisan::command('james:caminho {caminho=portugues-central : Ficheiro em database/data/caminhos}
    {--pasta= : Pasta com o XML de cada relação (número.xml), em vez de descarregar}
    {--conteudo : Atualiza só os textos e os pontos, sem refazer as etapas}', function (CaminhoImporter $importer, string $caminho) {
    $path = base_path("database/data/caminhos/{$caminho}.php");
    if (! preg_match('/^[a-z0-9-]+$/', $caminho) || ! is_file($path)) {
        $this->error("Não conheço o caminho {$caminho}.");

        return 1;
    }

    $config = require $path;

    if ($this->option('conteudo')) {
        $importer->content($caminho, $config);
        $this->info("Textos e pontos atualizados: {$config['name']}.");

        return 0;
    }

    $folder = $this->option('pasta');
    $routes = [];
    foreach ($config['osm_relations'] as $relation) {
        if (is_string($folder) && $folder !== '') {
            $xml = (string) file_get_contents("{$folder}/{$relation}.xml");
        } else {
            $this->line("A descarregar a relação {$relation} do OpenStreetMap…");
            $xml = Http::timeout(300)
                ->retry(4, 15000)
                ->withUserAgent('james/1.0 (plataforma de trilhos)')
                ->get("https://api.openstreetmap.org/api/0.6/relation/{$relation}/full")
                ->throw()
                ->body();
        }
        $routes[] = OsmRoute::fromXml($xml, $relation, $config['osm_roles'] ?? []);
    }

    $this->line('A criar as etapas (a altitude vem do modelo de terreno)…');
    // Tudo ou nada: sem planos, o Caminho não chega a aparecer no site.
    $plans = DB::transaction(fn () => $importer->plans($importer->content($caminho, $config), $config, $routes));

    foreach ($plans as $plan) {
        $this->info($plan->name);
        $this->table(['Etapa', 'Distância', 'Subida'], $plan->legs()->with('track')->get()->map(fn ($leg) => [
            $leg->name,
            number_format($leg->track->distance_m / 1000, 1, ',', ' ').' km',
            round((float) $leg->track->elevation_gain_m).' m',
        ])->all());
    }
    $this->info("Caminho publicado: /caminhos/{$caminho}");

    return 0;
})->purpose('Publica um Caminho de Santiago ou uma Grande Rota: textos, pontos e etapas a pé e de bicicleta');

Artisan::command('james:pois-osm {rota : Slug da rota}
    {--distancia=300 : Distância máxima ao traçado, em metros}
    {--fonte=overpass : overpass ou api (API principal do OSM, em mosaicos)}', function (OsmPoiSource $source, OsmPoiImporter $importer, string $rota) {
    $itinerary = Itinerary::query()->where('slug', $rota)->first();
    if (! $itinerary) {
        $this->error("Não existe a rota {$rota}.");

        return 1;
    }

    $fonte = $this->option('fonte');
    if (! in_array($fonte, ['overpass', 'api'], true)) {
        $this->error('A fonte tem de ser overpass ou api.');

        return 1;
    }

    $progress = fn (string $message) => $this->line($message);
    try {
        $features = $fonte === 'api'
            ? $source->viaApi($itinerary, $progress)
            : $source->viaOverpass($itinerary, $progress);
    } catch (RuntimeException $e) {
        $this->error($e->getMessage().' Nada foi importado.');

        return 1;
    }

    $distance = is_numeric($this->option('distancia')) ? (float) $this->option('distancia') : 300.0;
    $stats = $importer->import($features, $itinerary, $distance);
    $source->forget($itinerary);

    $this->info(sprintf(
        '%d POIs novos, %d atualizados (%d longe do traçado, %d elementos sem interesse).',
        $stats['created'],
        $stats['updated'],
        $stats['far'],
        $stats['ignored'],
    ));

    return 0;
})->purpose('Importa do OpenStreetMap os POIs (albergues, fontes, igrejas...) à volta de uma rota');

Artisan::command('james:lembretes', function (BookingReminders $reminders) {
    $this->info("Lembretes enviados: {$reminders->send()}.");
})->purpose('Avisa quem pediu para ser lembrado de reservar onde dormir');

Artisan::command('james:pois-trilhos', function (TrackSurroundings $surroundings) {
    ['done' => $done, 'failed' => $failed] = $surroundings->retry();
    $this->info("Trilhos com sítios novos: {$done}. Ainda sem resposta: {$failed}.");
})->purpose('Repete as pesquisas de POIs à volta de trilhos a que o OpenStreetMap não respondeu');

Artisan::command('james:avisos-tempo', function (OfficialWarnings $warnings) {
    foreach ($warnings->refresh() as $source => $count) {
        $this->line($source.': '.($count ?? 'sem resposta, fica o que havia'));
    }
})->purpose('Lê os avisos de mau tempo e o risco de incêndio (IPMA e AEMET)');

Artisan::command('james:tempo-vespera', function (EveningBefore $evening) {
    $this->info("Avisos do tempo enviados: {$evening->send()}.");
})->purpose('Avisa quem faz uma rota do mau tempo do dia seguinte');

Artisan::command('james:clima {--pontos=18 : Pontos novos, no máximo; cada um conta por 261 pedidos ao Open-Meteo}', function (Climates $climates) {
    ['done' => $done, 'left' => $left] = $climates->fill(max(1, (int) $this->option('pontos')), $this->line(...));
    $this->info("Pontos novos: {$done}. Por fazer: {$left}.");
})->purpose('Calcula o tempo habitual em cada mês nos Caminhos e GR (10 anos de dados)');

// O Overpass recusa pedidos muitas vezes, mas costuma responder passado algum tempo.
Schedule::command('james:pois-trilhos')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();

// De hora a hora: um lembrete marcado para hoje ainda chega hoje.
Schedule::command('james:lembretes')->hourly()->between('8:00', '22:00')->timezone(BookingReminders::TIMEZONE)->withoutOverlapping();

Schedule::command('james:avisos-tempo')->everyThirtyMinutes()->withoutOverlapping(10)->runInBackground();

// Ao fim do dia, quando já se sabe o de amanhã; repete-se para apanhar avisos que saiam mais tarde.
Schedule::command('james:tempo-vespera')->hourly()->between('18:00', '21:30')->timezone(BookingReminders::TIMEZONE)->withoutOverlapping();

// De noite e aos poucos, por causa do limite diário do Open-Meteo; sem pontos por fazer, não pede nada.
Schedule::command('james:clima')->dailyAt('03:30')->withoutOverlapping()->runInBackground();
