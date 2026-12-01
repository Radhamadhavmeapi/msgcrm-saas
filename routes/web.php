<?php

use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\ModuleController;
use App\Http\Controllers\App\NumberController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\Settings\WorkspaceSettingsController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

// Invitation links work for guests too (they log in or sign up, then come back).
Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->name('invitations.accept');

    Route::get('workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
    Route::post('workspaces/{workspace}/leave', [WorkspaceController::class, 'leave'])->name('workspaces.leave');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');

    // Customer app: needs an active current workspace.
    Route::middleware('workspace')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('settings/workspace', [WorkspaceSettingsController::class, 'edit'])->name('workspace.edit');
        Route::patch('settings/workspace', [WorkspaceSettingsController::class, 'update'])->name('workspace.update');

        Route::get('settings/members', [MemberController::class, 'index'])->name('members.index');
        Route::patch('settings/members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('settings/members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::post('settings/invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:20,1')->name('invitations.store');
        Route::delete('settings/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

        Route::get('numbers', [NumberController::class, 'index'])->name('numbers.index');
        Route::post('numbers', [NumberController::class, 'store'])->middleware('throttle:20,1')->name('numbers.store');
        Route::get('numbers/{number}', [NumberController::class, 'show'])->whereNumber('number')->name('numbers.show');
        Route::patch('numbers/{number}', [NumberController::class, 'update'])->whereNumber('number')->name('numbers.update');
        Route::post('numbers/{number}/connect', [NumberController::class, 'connect'])->whereNumber('number')->middleware('throttle:20,1')->name('numbers.connect');
        Route::post('numbers/{number}/reconnect', [NumberController::class, 'reconnect'])->whereNumber('number')->name('numbers.reconnect');
        Route::post('numbers/{number}/logout', [NumberController::class, 'logout'])->whereNumber('number')->name('numbers.logout');
        Route::delete('numbers/{number}', [NumberController::class, 'destroy'])->whereNumber('number')->name('numbers.destroy');
        Route::post('numbers/{number}/test-message', [NumberController::class, 'testMessage'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.test-message');

        Route::get('{module}', [ModuleController::class, 'show'])
            ->whereIn('module', array_keys(ModuleController::MODULES))
            ->name('module');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/reseller.php';
require __DIR__.'/admin.php';
