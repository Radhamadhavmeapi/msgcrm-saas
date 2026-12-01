<?php

use App\Http\Controllers\Internal\EngineEventController;
use App\Http\Middleware\VerifyEngineSignature;
use Illuminate\Support\Facades\Route;

// Engine -> Laravel callbacks. No session/CSRF/brand middleware: the HMAC signature is the auth.
Route::post('internal/engine/events', EngineEventController::class)
    ->middleware([VerifyEngineSignature::class, 'throttle:600,1'])
    ->name('internal.engine.events');
