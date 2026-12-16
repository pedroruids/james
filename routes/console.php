<?php

use App\Itineraries\CaminhoImporter;
use App\Models\Itinerary;
use App\Models\User;
use App\Osm\OsmPoiSource;
use App\Osm\OsmRoute;
use App\Pois\OsmPoiImporter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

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
    {--owner= : Email do dono da rota}
    {--file= : XML de /api/0.6/relation/{id}/full já descarregado}
    {--replace : Apaga a rota com o mesmo nome deste dono antes de importar}', function (CaminhoImporter $importer, string $caminho) {
    $path = base_path("database/data/caminhos/{$caminho}.php");
    if (! preg_match('/^[a-z0-9-]+$/', $caminho) || ! is_file($path)) {
        $this->error("Não conheço o caminho {$caminho}.");

        return 1;
    }

    $config = require $path;

    $email = $this->option('owner');
    $owner = is_string($email) ? User::query()->where('email', $email)->first() : null;
    if (! $owner) {
        $this->error('Indica o dono da rota com --owner=email (tem de existir).');

        return 1;
    }

    $existing = $owner->itineraries()->where('name', $config['name'])->first();
    if ($existing && ! $this->option('replace')) {
        $this->error("{$owner->name} já tem a rota \"{$config['name']}\". Usa --replace para a refazer.");

        return 1;
    }

    $file = $this->option('file');
    if (is_string($file) && $file !== '') {
        $xml = (string) file_get_contents($file);
    } else {
        $this->line("A descarregar a relação {$config['osm_relation']} do OpenStreetMap…");
        $xml = Http::timeout(300)
            ->withUserAgent('james/1.0 (plataforma de trilhos)')
            ->get("https://api.openstreetmap.org/api/0.6/relation/{$config['osm_relation']}/full")
            ->throw()
            ->body();
    }

    $route = OsmRoute::fromXml($xml, (int) $config['osm_relation']);
    $chain = $route->chain();
    if ($chain['gaps'] > 0) {
        $this->warn("O traçado tem {$chain['gaps']} falha(s) entre vias seguidas: confirma o resultado no mapa.");
    }

    if ($existing) {
        $trackIds = $existing->legs()->pluck('track_id');
        $existing->delete();
        $owner->tracks()->whereIn('id', $trackIds)->get()->each(function ($track) {
            Storage::disk($track->source_disk)->delete($track->source_path);
            $track->delete();
        });
    }

    $this->line('A criar as etapas (a altitude vem do modelo de terreno)…');
    $itinerary = $importer->import($owner, $config, $route);

    $this->table(['Etapa', 'Distância'], $itinerary->legs()->with('track')->get()->map(fn ($leg) => [
        $leg->name,
        number_format($leg->track->distance_m / 1000, 1, ',', ' ').' km',
    ])->all());
    $this->info("Rota criada: /rotas/{$itinerary->slug}");

    return 0;
})->purpose('Importa um Caminho de Santiago do OpenStreetMap como rota com etapas');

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

    $this->info(sprintf(
        '%d POIs novos, %d atualizados (%d longe do traçado, %d elementos sem interesse).',
        $stats['created'],
        $stats['updated'],
        $stats['far'],
        $stats['ignored'],
    ));

    return 0;
})->purpose('Importa do OpenStreetMap os POIs (albergues, fontes, igrejas...) à volta de uma rota');
