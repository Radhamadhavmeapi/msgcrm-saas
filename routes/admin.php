<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ResellerController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Super admin panel (PLAN §6).
Route::middleware(['auth', 'verified', 'super-admin', 'not-impersonating'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');

    Route::get('resellers', [ResellerController::class, 'index'])->name('resellers.index');
    Route::get('resellers/create', [ResellerController::class, 'create'])->name('resellers.create');
    Route::post('resellers', [ResellerController::class, 'store'])->name('resellers.store');
    Route::get('resellers/{reseller}/edit', [ResellerController::class, 'edit'])->name('resellers.edit');
    Route::patch('resellers/{reseller}', [ResellerController::class, 'update'])->name('resellers.update');
    Route::post('resellers/{reseller}/suspend', [ResellerController::class, 'suspend'])->name('resellers.suspend');
    Route::post('resellers/{reseller}/activate', [ResellerController::class, 'activate'])->name('resellers.activate');

    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces/bulk', [WorkspaceController::class, 'bulk'])->name('workspaces.bulk');
    Route::post('workspaces/{workspace}/suspend', [WorkspaceController::class, 'suspend'])->name('workspaces.suspend');
    Route::post('workspaces/{workspace}/activate', [WorkspaceController::class, 'activate'])->name('workspaces.activate');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users/bulk', [UserController::class, 'bulk'])->name('users.bulk');
    Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
    Route::post('users/{user}/unsuspend', [UserController::class, 'unsuspend'])->name('users.unsuspend');
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('users.impersonate');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});

Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])
    ->middleware('auth')->name('impersonation.stop');
