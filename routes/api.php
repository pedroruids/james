<?php

use App\Http\Controllers\Api\PoiController;
use App\Http\Controllers\Api\TrackController;
use Illuminate\Support\Facades\Route;

// API pública de leitura (app móvel, Karoo, Garmin...). A autenticação por
// token (Sanctum) entra quando a app móvel começar a escrever dados.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('tracks', [TrackController::class, 'index'])->name('api.tracks.index');
    Route::get('tracks/{track}', [TrackController::class, 'show'])->whereNumber('track')->name('api.tracks.show');
    Route::get('pois', [PoiController::class, 'index'])->name('api.pois.index');
});
