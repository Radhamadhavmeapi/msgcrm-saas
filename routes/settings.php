<?php

use App\Http\Controllers\Settings\NotificationPreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\PushController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/workspace')->name('settings');

    Route::get('settings/notifications', [NotificationPreferencesController::class, 'edit'])->name('notifications.edit');
    Route::put('settings/notifications', [NotificationPreferencesController::class, 'update'])->name('notifications.update');
    Route::post('push/subscriptions', [PushController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('push/subscriptions', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::post('push/test', [PushController::class, 'test'])->middleware('throttle:5,1')->name('push.test');
    Route::put('settings/chat-alerts', [PushController::class, 'alerts'])->name('chat-alerts.update');
    Route::post('onboarding', [NotificationPreferencesController::class, 'onboarding'])->middleware('throttle:30,1')->name('onboarding.update');
    Route::get('help', fn (\App\Support\Branding\Brand $brand) => \Inertia\Inertia::render('help/index', ['articles' => \App\Support\Docs\HelpArticles::all($brand->appName)]))->name('help');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified', 'not-impersonating'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
