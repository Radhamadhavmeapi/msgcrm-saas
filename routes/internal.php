<?php

use App\Http\Controllers\Internal\EngineEventController;
use App\Http\Controllers\Internal\FlowWebhookController;
use App\Http\Middleware\VerifyEngineSignature;
use Illuminate\Support\Facades\Route;

// Engine -> Laravel callbacks. No session/CSRF/brand middleware: the HMAC signature is the auth.
Route::post('internal/engine/events', EngineEventController::class)
    ->middleware([VerifyEngineSignature::class, 'throttle:600,1'])
    ->name('internal.engine.events');

// Chatbot webhook trigger (work order §9): the secret token in the URL is the auth.
Route::post('hooks/flows/{token}', FlowWebhookController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1')
    ->name('hooks.flows');
