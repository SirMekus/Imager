<?php

use App\Http\Controllers\ImageController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/generate')->name('dashboard');

    Route::get('generate', [ImageController::class, 'create'])->name('generations.create');
    Route::post('generations/estimate', [ImageController::class, 'estimate'])
        ->middleware('throttle:120,1')
        ->name('generations.estimate');
    Route::get('generations', [ImageController::class, 'index'])->name('generations.index');
    Route::post('generations', [ImageController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('generations.store');
    Route::get('generations/{imageLog}', [ImageController::class, 'show'])->name('generations.show');
    Route::post('generations/{imageLog}/submit', [ImageController::class, 'submit'])
        ->middleware('throttle:20,1')
        ->name('generations.submit');
});

require __DIR__.'/settings.php';
