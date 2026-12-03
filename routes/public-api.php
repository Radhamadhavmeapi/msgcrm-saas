<?php

use App\Http\Controllers\Api\PublicApi\LeadController;
use App\Http\Middleware\PublicApiCors;
use Illuminate\Support\Facades\Route;

// Public, unauthenticated endpoints for the marketing site (msgcrm.in). Prefix /api/public; no session
// or CSRF; CORS limited to the marketing origins. Finer limits (per IP / phone / e-mail) are in LeadIntake.
Route::middleware([PublicApiCors::class])->group(function () {
    Route::match(['POST', 'OPTIONS'], 'leads', [LeadController::class, 'store'])->middleware('throttle:30,1')->name('public.leads');
});
