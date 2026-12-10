<?php

use App\Http\Controllers\Admin\ConsoleController;
use App\Http\Controllers\Admin\GenerationController as AdminGenerationController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\ImageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Where Fortify sends users after login: admins only use the report.
    Route::get('dashboard', fn (Request $request) => $request->user()->isAdmin()
        ? to_route('admin.report')
        : to_route('generations.create'))->name('dashboard');

    Route::middleware('not-admin')->group(function () {
        Route::get('generate', [ImageController::class, 'create'])->name('generations.create');
        Route::post('generations/estimate', [ImageController::class, 'estimate'])
            ->middleware('throttle:120,1')
            ->name('generations.estimate');
        Route::get('generations', [ImageController::class, 'index'])->name('generations.index');
        Route::post('generations', [ImageController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('generations.store');
        Route::get('generations/{imageLog}', [ImageController::class, 'show'])
            ->can('view', 'imageLog')
            ->name('generations.show');
        Route::post('generations/{imageLog}/submit', [ImageController::class, 'submit'])
            ->can('view', 'imageLog')
            ->middleware('throttle:20,1')
            ->name('generations.submit');

        Route::get('credits', [CreditController::class, 'index'])->name('credits.index');
        Route::post('credits', [CreditController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('credits.store');
    });

    Route::get('admin/report', ReportController::class)
        ->middleware('can:view-admin-report')
        ->name('admin.report');

    // Every user's generations, read-only. Admins can't create or retry.
    Route::middleware('can:view-all-generations')->group(function () {
        Route::get('admin/generations', [AdminGenerationController::class, 'index'])->name('admin.generations.index');
        Route::get('admin/generations/{imageLog}', [AdminGenerationController::class, 'show'])->name('admin.generations.show');
    });

    // Runs artisan commands, for hosts without shell access. Admins only,
    // and they must re-enter their password first (valid for 3 hours).
    Route::middleware(['can:run-console-commands', 'password.confirm'])->group(function () {
        Route::get('admin/console', [ConsoleController::class, 'index'])->name('admin.console');
        Route::post('admin/console', [ConsoleController::class, 'run'])
            ->middleware('throttle:30,1')
            ->name('admin.console.run');
    });
});

require __DIR__.'/settings.php';
