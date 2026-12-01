<?php

use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\ModuleController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('{module}', [ModuleController::class, 'show'])
        ->whereIn('module', array_keys(ModuleController::MODULES))
        ->name('module');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');
});

require __DIR__.'/settings.php';
