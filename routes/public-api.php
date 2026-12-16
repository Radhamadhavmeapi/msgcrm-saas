<?php

use App\Http\Controllers\Api\PublicApi\EpisodeController;
use App\Http\Controllers\Api\PublicApi\LeadController;
use App\Http\Middleware\PublicApiCors;
use Illuminate\Support\Facades\Route;

// Public, unauthenticated endpoints for the marketing site (msgcrm.in). Prefix /api/public; no session
// or CSRF; CORS limited to the marketing origins. Finer limits (per IP / phone / e-mail) are in LeadIntake.
Route::middleware([PublicApiCors::class])->group(function () {
    Route::match(['POST', 'OPTIONS'], 'leads', [LeadController::class, 'store'])->middleware('throttle:30,1')->name('public.leads');
    // Partner plans for msgcrm.in/partners (cached 10 minutes; prices editable in Admin → Partner plans).
    Route::match(['GET', 'OPTIONS'], 'partner-plans', [LeadController::class, 'partnerPlans'])->middleware('throttle:120,1')->name('public.partner-plans');
    // Episodes for msgcrm.in (Admin → Website → Episodes; App\Support\Episodes): list + one video, cached 5 minutes; view counter.
    Route::match(['GET', 'OPTIONS'], 'episodes', [EpisodeController::class, 'index'])->middleware('throttle:300,1')->name('public.episodes');
    Route::match(['GET', 'OPTIONS'], 'episodes/{slug}', [EpisodeController::class, 'show'])->where('slug', '[a-z0-9][a-z0-9-]{0,200}')->middleware('throttle:300,1')->name('public.episodes.show');
    Route::match(['POST', 'OPTIONS'], 'episodes/{episode}/view', [EpisodeController::class, 'view'])->whereNumber('episode')->middleware('throttle:120,60')->name('public.episodes.view');
});
