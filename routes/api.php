<?php

use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Loaded without the "web" group: no session, no CSRF. Authenticity comes
// from each provider's signature check (WebhookHandler::verify).
Route::post('webhook/{gateway}', WebhookController::class)->name('webhook');
