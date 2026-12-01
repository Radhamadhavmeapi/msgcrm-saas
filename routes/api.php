<?php

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\DocsController;
use App\Http\Middleware\Api\AuthenticateApiKey;
use App\Http\Middleware\Api\Idempotency;
use Illuminate\Support\Facades\Route;

// REST API v1 (work order §14). Prefix /api/v1; served on loginapi.msgcrm.in (and the app host).
Route::get('openapi.json', [DocsController::class, 'spec'])->name('api.openapi');

Route::middleware([AuthenticateApiKey::class, Idempotency::class])->group(function () {
    Route::get('me', [ApiController::class, 'me']);

    Route::middleware('api.scope:numbers.read')->group(function () {
        Route::get('numbers', [ApiController::class, 'numbers']);
        Route::get('numbers/{number}', [ApiController::class, 'showNumber'])->whereNumber('number');
        Route::get('numbers/{number}/qr', [ApiController::class, 'numberQr'])->whereNumber('number');
    });

    Route::post('messages', [ApiController::class, 'sendMessage'])->middleware('api.scope:messages.send');
    Route::post('messages/bulk', [ApiController::class, 'bulk'])->middleware('api.scope:messages.send');
    Route::get('messages/{message}', [ApiController::class, 'showMessage'])->whereNumber('message')->middleware('api.scope:messages.read');

    Route::get('contacts', [ApiController::class, 'contacts'])->middleware('api.scope:contacts.read');
    Route::get('contacts/{contact}', [ApiController::class, 'showContact'])->whereNumber('contact')->middleware('api.scope:contacts.read');
    Route::middleware('api.scope:contacts.write')->group(function () {
        Route::post('contacts', [ApiController::class, 'storeContact']);
        Route::patch('contacts/{contact}', [ApiController::class, 'updateContact'])->whereNumber('contact');
        Route::delete('contacts/{contact}', [ApiController::class, 'destroyContact'])->whereNumber('contact');
        Route::post('contacts/{contact}/tags', [ApiController::class, 'addTags'])->whereNumber('contact');
        Route::delete('contacts/{contact}/tags/{tag}', [ApiController::class, 'removeTag'])->whereNumber('contact');
    });

    Route::middleware('api.scope:groups')->group(function () {
        Route::get('numbers/{number}/groups', [ApiController::class, 'groups'])->whereNumber('number');
        Route::post('groups/{group}/messages', [ApiController::class, 'sendGroup'])->whereNumber('group');
    });

    Route::middleware('api.scope:campaigns')->group(function () {
        Route::post('campaigns', [ApiController::class, 'createCampaign']);
        Route::get('campaigns/{campaign}', [ApiController::class, 'showCampaign'])->whereNumber('campaign');
    });

    Route::post('flows/{flow}/trigger', [ApiController::class, 'triggerFlow'])->whereNumber('flow')->middleware('api.scope:flows');
});
