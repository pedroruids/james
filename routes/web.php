<?php

use App\Http\Controllers\TrackController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('tracks/create', [TrackController::class, 'create'])->name('tracks.create');
    Route::post('tracks', [TrackController::class, 'store'])->name('tracks.store');
    Route::delete('tracks/{track}', [TrackController::class, 'destroy'])->name('tracks.destroy');
});

// Explorar trilhos não exige conta.
Route::get('tracks', [TrackController::class, 'index'])->name('tracks.index');
Route::get('tracks/{track}', [TrackController::class, 'show'])->whereNumber('track')->name('tracks.show');
Route::get('tracks/{track}/download', [TrackController::class, 'download'])->whereNumber('track')->name('tracks.download');

require __DIR__.'/settings.php';
