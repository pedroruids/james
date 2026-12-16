<?php

use App\Http\Controllers\ItineraryController;
use App\Http\Controllers\ItineraryEntryController;
use App\Http\Controllers\ItineraryLegController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TrackEditorController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('tracks/create', [TrackController::class, 'create'])->name('tracks.create');
    Route::post('tracks', [TrackController::class, 'store'])->name('tracks.store');
    Route::delete('tracks/{track}', [TrackController::class, 'destroy'])->name('tracks.destroy');

    // Editor: desenhar e reutilizar troços de outros trilhos.
    Route::get('tracks/editor', [TrackEditorController::class, 'create'])->name('tracks.editor');
    Route::get('tracks/editor/trilhos', [TrackEditorController::class, 'candidates'])->name('tracks.editor.candidates');
    Route::get('tracks/editor/troco', [TrackEditorController::class, 'slice'])->name('tracks.editor.slice');
    Route::post('tracks/editor', [TrackEditorController::class, 'store'])->name('tracks.editor.store');

    // Rotas (vários tracks: etapas e opcionais) e o seu feed.
    Route::get('rotas/criar', [ItineraryController::class, 'create'])->name('itineraries.create');
    Route::post('rotas', [ItineraryController::class, 'store'])->name('itineraries.store');
    Route::get('rotas/{itinerary}/planear', [ItineraryController::class, 'edit'])->name('itineraries.edit');
    Route::patch('rotas/{itinerary}', [ItineraryController::class, 'update'])->name('itineraries.update');
    Route::delete('rotas/{itinerary}', [ItineraryController::class, 'destroy'])->name('itineraries.destroy');

    Route::post('rotas/{itinerary}/tracks', [ItineraryLegController::class, 'store'])->name('itineraries.legs.store');
    Route::patch('rotas/{itinerary}/tracks/{leg}', [ItineraryLegController::class, 'update'])->name('itineraries.legs.update');
    Route::delete('rotas/{itinerary}/tracks/{leg}', [ItineraryLegController::class, 'destroy'])->name('itineraries.legs.destroy');

    Route::post('rotas/{itinerary}/feed', [ItineraryEntryController::class, 'store'])->name('itineraries.entries.store');
    Route::delete('feed/{entry}', [ItineraryEntryController::class, 'destroy'])->name('itinerary-entries.destroy');
});

Route::get('rotas', [ItineraryController::class, 'index'])->name('itineraries.index');
Route::get('rotas/{itinerary}', [ItineraryController::class, 'show'])->name('itineraries.show');
Route::get('rotas/{itinerary}/gpx', [ItineraryController::class, 'download'])->name('itineraries.download');
Route::get('feed/{entry}/foto', [ItineraryEntryController::class, 'photo'])->name('itinerary-entries.photo');

// Explorar trilhos não exige conta.
Route::get('tracks', [TrackController::class, 'index'])->name('tracks.index');
Route::get('tracks/{track}', [TrackController::class, 'show'])->whereNumber('track')->name('tracks.show');
Route::get('tracks/{track}/download', [TrackController::class, 'download'])->whereNumber('track')->name('tracks.download');

require __DIR__.'/settings.php';
