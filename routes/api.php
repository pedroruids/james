<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\Api\ItineraryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PoiController;
use App\Http\Controllers\Api\TrackController;
use App\Http\Controllers\ItineraryEntryController;
use Illuminate\Support\Facades\Route;

// Leitura pública (app móvel, Karoo, Garmin...). Com token, inclui o que é do próprio.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('tracks', [TrackController::class, 'index'])->name('api.tracks.index');
    Route::get('tracks/{track}', [TrackController::class, 'show'])->whereNumber('track')->name('api.tracks.show');
    Route::get('itineraries', [ItineraryController::class, 'index'])->name('api.itineraries.index');
    Route::get('itineraries/{itinerary}', [ItineraryController::class, 'show'])->name('api.itineraries.show');
    Route::get('pois', [PoiController::class, 'index'])->name('api.pois.index');
    Route::get('pois/{poi}', [PoiController::class, 'show'])->whereNumber('poi')->name('api.pois.show');
});

// Entrar na app: mesmo limite de tentativas do login do site.
Route::post('auth/token', [AuthController::class, 'store'])->middleware('throttle:login')->name('api.auth.store');

Route::middleware(['auth:sanctum', 'verified', 'throttle:120,1'])->group(function () {
    Route::get('me', [AuthController::class, 'show'])->name('api.me');
    Route::delete('auth/token', [AuthController::class, 'destroy'])->name('api.auth.destroy');

    Route::post('tracks', [TrackController::class, 'store'])->name('api.tracks.store');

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

    Route::get('notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'markAsRead'])->name('api.notifications.read');
});
