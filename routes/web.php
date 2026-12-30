<?php

use App\Http\Controllers\Admin\PoiModerationController;
use App\Http\Controllers\CaminhoController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\FeedInteractionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ItineraryController;
use App\Http\Controllers\ItineraryEndController;
use App\Http\Controllers\ItineraryEntryController;
use App\Http\Controllers\ItineraryExtensionController;
use App\Http\Controllers\ItineraryLegController;
use App\Http\Controllers\ItineraryPlanController;
use App\Http\Controllers\ItinerarySharingController;
use App\Http\Controllers\ItineraryStagesController;
use App\Http\Controllers\ItineraryStartController;
use App\Http\Controllers\MyLibraryController;
use App\Http\Controllers\NearbyPlacesController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PoiController;
use App\Http\Controllers\RatingController;
use App\Http\Controllers\SealController;
use App\Http\Controllers\StravaImportController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TrackEditorController;
use App\Http\Controllers\TrackPlaceController;
use App\Http\Controllers\TrackSplitController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

// Página inicial: quem não tem sessão vê o que o james é; quem tem vai para o Início.
Route::get('/', HomeController::class)->name('home');

// Explorar: Caminhos, rotas, trilhos e sítios num só lugar. Não exige conta.
Route::get('explorar', ExploreController::class)->name('explore');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('feed', FeedController::class)->name('feed');
    Route::get('os-meus', MyLibraryController::class)->name('library');
    Route::inertia('criar', 'create')->name('create');
    Route::get('avisos', [NotificationController::class, 'index'])->name('notifications.index');
    Route::delete('avisos', [NotificationController::class, 'destroyAll'])->name('notifications.destroy');

    Route::get('tracks/create', [TrackController::class, 'create'])->name('tracks.create');
    Route::post('tracks', [TrackController::class, 'store'])->name('tracks.store');
    Route::get('tracks/importar/strava', [StravaImportController::class, 'create'])->name('tracks.strava');
    Route::post('tracks/importar/strava', [StravaImportController::class, 'store'])
        ->middleware('throttle:600,1')
        ->name('tracks.strava.store');
    Route::patch('tracks/{track}', [TrackController::class, 'update'])->whereNumber('track')->name('tracks.update');
    Route::delete('tracks/{track}', [TrackController::class, 'destroy'])->name('tracks.destroy');

    // Dividir um trilho grande em etapas: cria uma rota de vários dias.
    Route::get('tracks/{track}/dividir', [TrackSplitController::class, 'create'])->whereNumber('track')->name('tracks.split');
    Route::post('tracks/{track}/dividir', [TrackSplitController::class, 'store'])
        ->whereNumber('track')
        ->middleware('throttle:20,1')
        ->name('tracks.split.store');

    // Sítios num trilho: o que há perto, procurar no OpenStreetMap e a lista de cada pessoa.
    Route::whereNumber('track')->group(function () {
        Route::get('tracks/{track}/sitios', [NearbyPlacesController::class, 'track'])->name('tracks.places.nearby');
        Route::post('tracks/{track}/sitios/procurar', [NearbyPlacesController::class, 'searchTrack'])
            ->middleware('throttle:10,1')
            ->name('tracks.places.search');
        Route::post('tracks/{track}/sitios', [TrackPlaceController::class, 'store'])->name('tracks.places.store');
        Route::delete('tracks/{track}/sitios/{place}', [TrackPlaceController::class, 'destroy'])->name('tracks.places.destroy');
    });

    // Editor: desenhar e reutilizar troços de outros trilhos.
    Route::get('tracks/editor', [TrackEditorController::class, 'create'])->name('tracks.editor');
    Route::get('tracks/editor/trilhos', [TrackEditorController::class, 'candidates'])->name('tracks.editor.candidates');
    Route::get('tracks/editor/troco', [TrackEditorController::class, 'slice'])->name('tracks.editor.slice');
    Route::get('tracks/editor/encaixe', [TrackEditorController::class, 'snap'])
        ->middleware('throttle:120,1')
        ->name('tracks.editor.snap');
    Route::get('tracks/editor/altitude', [TrackEditorController::class, 'elevation'])
        ->middleware('throttle:240,1')
        ->name('tracks.editor.elevation');
    Route::post('tracks/editor', [TrackEditorController::class, 'store'])->name('tracks.editor.store');

    // Caminhos de Santiago: criar a sua rota a partir do plano oficial.
    Route::get('caminhos/{caminho}/fazer', [CaminhoController::class, 'start'])->name('caminhos.start');
    Route::post('caminhos/{caminho}/fazer', [CaminhoController::class, 'store'])->middleware('throttle:20,1')->name('caminhos.store');
    Route::get('caminhos/{caminho}/ligacao', [CaminhoController::class, 'link'])->middleware('throttle:60,1')->name('caminhos.link');

    // Rotas (vários tracks: etapas e opcionais) e o seu feed.
    Route::get('rotas/criar', [ItineraryController::class, 'create'])->name('itineraries.create');
    Route::post('rotas', [ItineraryController::class, 'store'])->name('itineraries.store');
    Route::get('rotas/{itinerary}/planear', [ItineraryController::class, 'edit'])->name('itineraries.edit');
    // Ajustar as etapas: onde acaba cada dia, à mão ou a partir de onde se dorme.
    Route::get('rotas/{itinerary}/etapas', [ItineraryStagesController::class, 'edit'])->name('itineraries.stages.edit');
    Route::put('rotas/{itinerary}/etapas', [ItineraryStagesController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('itineraries.stages.update');
    // Adicionar etapas: continuar, ou começar antes, por um Caminho.
    Route::get('rotas/{itinerary}/etapas/adicionar', [ItineraryExtensionController::class, 'index'])->name('itineraries.extension.index');
    Route::get('rotas/{itinerary}/etapas/adicionar/tracado', [ItineraryExtensionController::class, 'preview'])->name('itineraries.extension.preview');
    Route::post('rotas/{itinerary}/etapas/adicionar', [ItineraryExtensionController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('itineraries.extension.store');
    // Plano dos dias: onde dormir (com lembrete para reservar), comer e o que visitar.
    Route::get('rotas/{itinerary}/plano', [ItineraryPlanController::class, 'show'])->name('itineraries.plan');
    Route::get('rotas/{itinerary}/plano.ics', [ItineraryPlanController::class, 'calendar'])->name('itineraries.plan.calendar');
    Route::scopeBindings()->group(function () {
        Route::post('rotas/{itinerary}/plano', [ItineraryPlanController::class, 'store'])->name('itineraries.stops.store');
        Route::patch('rotas/{itinerary}/plano/{stop}', [ItineraryPlanController::class, 'update'])->name('itineraries.stops.update');
        Route::delete('rotas/{itinerary}/plano/{stop}', [ItineraryPlanController::class, 'destroy'])->name('itineraries.stops.destroy');
        Route::post('rotas/{itinerary}/plano/{stop}/fim-do-dia', [ItineraryPlanController::class, 'endDay'])
            ->middleware('throttle:20,1')
            ->name('itineraries.stops.end-day');
    });
    Route::patch('rotas/{itinerary}', [ItineraryController::class, 'update'])->name('itineraries.update');
    Route::delete('rotas/{itinerary}', [ItineraryController::class, 'destroy'])->name('itineraries.destroy');

    Route::get('rotas/{itinerary}/tracks/{leg}/sitios', [NearbyPlacesController::class, 'leg'])
        ->whereNumber('leg')->name('itineraries.legs.places.nearby');
    Route::post('rotas/{itinerary}/tracks/{leg}/sitios/procurar', [NearbyPlacesController::class, 'searchLeg'])
        ->whereNumber('leg')
        ->middleware('throttle:10,1')
        ->name('itineraries.legs.places.search');
    Route::post('rotas/{itinerary}/tracks', [ItineraryLegController::class, 'store'])->name('itineraries.legs.store');
    Route::patch('rotas/{itinerary}/tracks/{leg}', [ItineraryLegController::class, 'update'])->name('itineraries.legs.update');
    Route::delete('rotas/{itinerary}/tracks/{leg}', [ItineraryLegController::class, 'destroy'])->name('itineraries.legs.destroy');
    Route::post('rotas/{itinerary}/tracks/{leg}/unir', [ItineraryLegController::class, 'merge'])->name('itineraries.legs.merge');
    Route::post('rotas/{itinerary}/tracks/{leg}/dividir', [ItineraryLegController::class, 'split'])->name('itineraries.legs.split');

    Route::post('rotas/{itinerary}/feed', [ItineraryEntryController::class, 'store'])->name('itineraries.entries.store');
    Route::delete('feed/{entry}', [ItineraryEntryController::class, 'destroy'])->name('itinerary-entries.destroy');
    Route::post('feed/{entry}/comentarios', [FeedInteractionController::class, 'comment'])
        ->middleware('throttle:30,1')
        ->name('itinerary-entries.comments.store');
    Route::delete('comentarios/{comment}', [FeedInteractionController::class, 'destroyComment'])->name('itinerary-entries.comments.destroy');

    // Carimbos (o "gosto" do james): carimbar outra vez tira o carimbo.
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('feed/{entry}/carimbo', [SealController::class, 'entry'])->name('itinerary-entries.seal');
        Route::post('comentarios/{comment}/carimbo', [SealController::class, 'comment'])->name('itinerary-entries.comments.seal');
        Route::post('rotas/{itinerary}/carimbo', [SealController::class, 'itinerary'])->name('itineraries.seal');
        Route::post('tracks/{track}/carimbo', [SealController::class, 'track'])->whereNumber('track')->name('tracks.seal');
    });

    // Começar a rota (e acertar a hora). Anula-se apagando a entrada do feed.
    Route::post('rotas/{itinerary}/comecar', [ItineraryStartController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('itineraries.start');
    Route::post('rotas/{itinerary}/terminar', [ItineraryEndController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('itineraries.end');

    // Partilha: convidados, links de convite e chave do link.
    Route::scopeBindings()->group(function () {
        Route::post('rotas/{itinerary}/convidados', [ItinerarySharingController::class, 'storeMember'])->name('itineraries.members.store');
        Route::patch('rotas/{itinerary}/convidados/{member}', [ItinerarySharingController::class, 'updateMember'])->name('itineraries.members.update');
        Route::delete('rotas/{itinerary}/convidados/{member}', [ItinerarySharingController::class, 'destroyMember'])->name('itineraries.members.destroy');
        Route::post('rotas/{itinerary}/convites', [ItinerarySharingController::class, 'storeInvite'])->name('itineraries.invites.store');
        Route::delete('rotas/{itinerary}/convites/{invite:id}', [ItinerarySharingController::class, 'destroyInvite'])->name('itineraries.invites.destroy');
        Route::post('rotas/{itinerary}/link', [ItinerarySharingController::class, 'regenerateLink'])->name('itineraries.link.regenerate');
    });
    Route::get('convite/{invite}', [ItinerarySharingController::class, 'accept'])->name('itineraries.invites.accept');

    // POIs: propostas da comunidade, avaliações e moderação.
    Route::get('pois/propor', [PoiController::class, 'create'])->name('pois.create');
    Route::get('pois/link-do-mapa', [PoiController::class, 'mapLink'])->middleware('throttle:30,1')->name('pois.map-link');
    Route::post('pois', [PoiController::class, 'store'])->name('pois.store');
    Route::delete('pois/{poi}', [PoiController::class, 'destroy'])->name('pois.destroy');
    Route::post('pois/{poi}/gerir', [PoiController::class, 'claim'])->name('pois.claim');
    Route::get('pois/{poi}/editar', [PoiController::class, 'edit'])->name('pois.edit');
    Route::patch('pois/{poi}', [PoiController::class, 'update'])->name('pois.update');

    Route::post('pois/{poi}/avaliacao', [RatingController::class, 'ratePoi'])->name('pois.rating.store');
    Route::delete('pois/{poi}/avaliacao', [RatingController::class, 'unratePoi'])->name('pois.rating.destroy');
    Route::post('rotas/{itinerary}/avaliacao', [RatingController::class, 'rateItinerary'])->name('itineraries.rating.store');
    Route::delete('rotas/{itinerary}/avaliacao', [RatingController::class, 'unrateItinerary'])->name('itineraries.rating.destroy');

    Route::get('admin/pois', [PoiModerationController::class, 'index'])->name('admin.pois.index');
    Route::patch('admin/pois/{poi}', [PoiModerationController::class, 'update'])->name('admin.pois.update');
    Route::patch('admin/pedidos/{claim}', [PoiModerationController::class, 'reviewClaim'])->name('admin.claims.update');
});

Route::get('caminhos', [CaminhoController::class, 'index'])->name('caminhos.index');
Route::get('caminhos/{caminho}', [CaminhoController::class, 'show'])->name('caminhos.show');
Route::get('caminhos/{caminho}/etapas/{day}', [CaminhoController::class, 'stage'])->whereNumber('day')->name('caminhos.stage');

Route::get('rotas', [ItineraryController::class, 'index'])->name('itineraries.index');
Route::get('rotas/{itinerary}', [ItineraryController::class, 'show'])->name('itineraries.show');
Route::get('rotas/{itinerary}/gpx', [ItineraryController::class, 'download'])->name('itineraries.download');
Route::get('rotas/{itinerary}/tracks/{leg}/percurso.{format}', [CourseController::class, 'leg'])
    ->whereNumber('leg')->whereIn('format', ['gpx', 'fit'])->name('itineraries.legs.course');
Route::get('feed/{entry}/foto', [ItineraryEntryController::class, 'photo'])->name('itinerary-entries.photo');

Route::get('pois', [PoiController::class, 'index'])->name('pois.index');
Route::get('pois/mapa', [PoiController::class, 'map'])->name('pois.map');
Route::get('pois/{poi}', [PoiController::class, 'show'])->whereNumber('poi')->name('pois.show');

// Explorar trilhos não exige conta.
Route::get('tracks', [TrackController::class, 'index'])->name('tracks.index');
Route::get('tracks/{track}', [TrackController::class, 'show'])->whereNumber('track')->name('tracks.show');
Route::get('tracks/{track}/resumo', [TrackController::class, 'summary'])->whereNumber('track')->name('tracks.summary');
Route::get('tracks/{track}/download', [TrackController::class, 'download'])->whereNumber('track')->name('tracks.download');
Route::get('tracks/{track}/gpx', [TrackController::class, 'gpx'])->whereNumber('track')->name('tracks.gpx');
// Para aparelhos: só a linha (e os sítios), em GPX ou FIT.
Route::get('tracks/{track}/percurso.{format}', [CourseController::class, 'track'])
    ->whereNumber('track')->whereIn('format', ['gpx', 'fit'])->name('tracks.course');

// O tempo onde se vai passar, à hora a que se passa. Pede-se depois de a página abrir.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('tracks/{track}/tempo', [WeatherController::class, 'track'])->whereNumber('track')->name('tracks.weather');
    Route::get('rotas/{itinerary}/tempo', [WeatherController::class, 'itinerary'])->name('itineraries.weather');
});

require __DIR__.'/settings.php';
