<?php

use App\Http\Controllers\Internal\EngineEventController;
use App\Http\Controllers\Internal\FlowWebhookController;
use App\Http\Controllers\Internal\HealthController;
use App\Http\Controllers\Internal\IntegrationHookController;
use App\Http\Controllers\Internal\RazorpayWebhookController;
use App\Http\Middleware\VerifyEngineSignature;
use Illuminate\Support\Facades\Route;

// Engine -> Laravel callbacks. No session/CSRF/brand middleware: the HMAC signature is the auth.
Route::post('internal/engine/events', EngineEventController::class)
    ->middleware([VerifyEngineSignature::class, 'throttle:600,1'])
    ->name('internal.engine.events');

// Health check for external uptime monitors (docs/MONITORING.md). No session; cached 15 s.
Route::get('health', HealthController::class)->middleware('throttle:120,1')->name('health');

// Chatbot webhook trigger (work order §9): the secret token in the URL is the auth.
Route::post('hooks/flows/{token}', FlowWebhookController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1')
    ->name('hooks.flows');

// Store / automation-tool webhooks (work order §15).
Route::post('hooks/in/{token}', IntegrationHookController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:300,1')
    ->name('hooks.integrations');

// Razorpay payment webhooks (work order §16).
Route::post('hooks/razorpay/{reseller?}', RazorpayWebhookController::class)->where('reseller', '[a-z0-9-]{2,40}')->middleware('throttle:120,1')->name('hooks.razorpay');
