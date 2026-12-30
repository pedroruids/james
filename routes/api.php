<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CaminhoController;
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\ItineraryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\PoiController;
use App\Http\Controllers\Api\TrackController;
use App\Http\Controllers\Api\WeatherController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\ItineraryEntryController;
use App\Http\Controllers\WeatherController as DayWeatherController;
use Illuminate\Support\Facades\Route;

// Leitura pública (app móvel, Karoo, Garmin...). Com token, inclui o que é do próprio.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('tracks', [TrackController::class, 'index'])->name('api.tracks.index');
    Route::get('tracks/{track}', [TrackController::class, 'show'])->whereNumber('track')->name('api.tracks.show');
    Route::get('itineraries', [ItineraryController::class, 'index'])->name('api.itineraries.index');
    // Ficheiro para o aparelho (Karoo, Garmin, Wahoo).
    Route::get('tracks/{track}/course.{format}', [CourseController::class, 'track'])
        ->whereNumber('track')->whereIn('format', ['gpx', 'fit'])->name('api.tracks.course');
    Route::get('itineraries/{itinerary}/legs/{leg}/course.{format}', [CourseController::class, 'leg'])
        ->whereNumber('leg')->whereIn('format', ['gpx', 'fit'])->name('api.itineraries.legs.course');
    Route::get('itineraries/{itinerary}', [ItineraryController::class, 'show'])->name('api.itineraries.show');
    // O tempo num trilho (`dia`, `hora`) e em cada dia de uma rota, como no site.
    Route::get('tracks/{track}/weather', [DayWeatherController::class, 'track'])->whereNumber('track')->name('api.tracks.weather');
    Route::get('itineraries/{itinerary}/weather', [DayWeatherController::class, 'itinerary'])->name('api.itineraries.weather');
    Route::get('caminhos', [CaminhoController::class, 'index'])->name('api.caminhos.index');
    Route::get('pois', [PoiController::class, 'index'])->name('api.pois.index');
    Route::get('pois/categories', [PoiController::class, 'categories'])->name('api.pois.categories');
    Route::get('pois/{poi}', [PoiController::class, 'show'])->whereNumber('poi')->name('api.pois.show');
});

// Entrar na app: mesmo limite de tentativas do login do site.
Route::post('auth/token', [AuthController::class, 'store'])->middleware('throttle:login')->name('api.auth.store');

Route::middleware(['auth:sanctum', 'verified', 'throttle:120,1'])->group(function () {
    Route::get('me', [AuthController::class, 'show'])->name('api.me');
    Route::delete('auth/token', [AuthController::class, 'destroy'])->name('api.auth.destroy');

    // A rota que está a decorrer, ou a próxima.
    Route::get('home', HomeController::class)->name('api.home');

    Route::post('tracks', [TrackController::class, 'store'])->name('api.tracks.store');
    Route::patch('tracks/{track}', [TrackController::class, 'update'])->whereNumber('track')->name('api.tracks.update');
    // O dia da rota a que pertence o que se fez.
    Route::get('tracks/{track}/matches', [TrackController::class, 'matches'])->whereNumber('track')->name('api.tracks.matches');
    Route::put('tracks/{track}/itinerary', [TrackController::class, 'link'])->whereNumber('track')->name('api.tracks.link');
    Route::delete('tracks/{track}/itinerary', [TrackController::class, 'unlink'])->whereNumber('track')->name('api.tracks.unlink');

    Route::patch('itineraries/{itinerary}', [ItineraryController::class, 'update'])->name('api.itineraries.update');
    Route::get('itineraries/{itinerary}/share', [ItineraryController::class, 'share'])->name('api.itineraries.share');
    Route::post('itineraries/{itinerary}/invites', [ItineraryController::class, 'invite'])->name('api.itineraries.invites.store');
    Route::post('itineraries/{itinerary}/legs', [ItineraryController::class, 'addLeg'])->name('api.itineraries.legs.store');
    Route::post('itineraries/{itinerary}/entries', [FeedController::class, 'store'])->name('api.itineraries.entries.store');

    // Dormir e comer: o que há perto de cada dia e o que se escolheu.
    Route::scopeBindings()->group(function () {
        Route::get('itineraries/{itinerary}/legs/{leg:id}/nearby', [PlanController::class, 'nearby'])
            ->whereNumber('leg')->name('api.itineraries.legs.nearby');
        Route::post('itineraries/{itinerary}/stops', [PlanController::class, 'store'])->name('api.itineraries.stops.store');
        Route::patch('itineraries/{itinerary}/stops/{stop:id}', [PlanController::class, 'update'])
            ->whereNumber('stop')->name('api.itineraries.stops.update');
        Route::delete('itineraries/{itinerary}/stops/{stop:id}', [PlanController::class, 'destroy'])
            ->whereNumber('stop')->name('api.itineraries.stops.destroy');
    });

    Route::get('feed', [FeedController::class, 'index'])->name('api.feed');
    Route::get('entries/{entry}', [FeedController::class, 'show'])->name('api.entries.show');
    Route::get('entries/{entry}/photo', [ItineraryEntryController::class, 'photo'])->name('api.entries.photo');
    Route::post('entries/{entry}/comments', [FeedController::class, 'comment'])
        ->middleware('throttle:30,1')
        ->name('api.entries.comments.store');
    Route::delete('comments/{comment}', [FeedController::class, 'destroyComment'])->name('api.comments.destroy');

    // Carimbar outra vez tira o carimbo.
    Route::post('entries/{entry}/seal', [FeedController::class, 'sealEntry'])->name('api.entries.seal');
    Route::post('comments/{comment}/seal', [FeedController::class, 'sealComment'])->name('api.comments.seal');
    Route::post('itineraries/{itinerary}/seal', [FeedController::class, 'sealItinerary'])->name('api.itineraries.seal');
    Route::post('tracks/{track}/seal', [FeedController::class, 'sealTrack'])->whereNumber('track')->name('api.tracks.seal');

    // Comecei a rota (o dono e os companheiros).
    Route::post('itineraries/{itinerary}/start', [ItineraryController::class, 'start'])->name('api.itineraries.start');
    Route::delete('itineraries/{itinerary}/start', [ItineraryController::class, 'undoStart'])->name('api.itineraries.start.undo');
    Route::post('itineraries/{itinerary}/end', [ItineraryController::class, 'end'])->name('api.itineraries.end');
    Route::delete('itineraries/{itinerary}/end', [ItineraryController::class, 'undoEnd'])->name('api.itineraries.end.undo');

    // Vai chover nos sítios por onde se vai passar?
    Route::post('weather/rain', [WeatherController::class, 'rain'])->name('api.weather.rain');

    Route::get('notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'markAsRead'])->name('api.notifications.read');
});
