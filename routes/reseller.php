<?php

use App\Http\Controllers\Reseller\BrandingController;
use App\Http\Controllers\Reseller\CustomerController;
use App\Http\Controllers\Reseller\DomainController;
use App\Http\Controllers\Reseller\OverviewController;
use Illuminate\Support\Facades\Route;

// Reseller panel (PLAN §6). EnsureReseller binds the signed-in owner's Reseller, which every
// controller receives by type-hint; there is no {reseller} route parameter to tamper with.
Route::middleware(['auth', 'verified', 'reseller'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::post('customers/bulk', [CustomerController::class, 'bulk'])->name('customers.bulk');
    Route::post('customers/{customer}/suspend', [CustomerController::class, 'suspend'])->whereNumber('customer')->name('customers.suspend');
    Route::post('customers/{customer}/activate', [CustomerController::class, 'activate'])->whereNumber('customer')->name('customers.activate');

    Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
    Route::post('branding', [BrandingController::class, 'update'])->name('branding.update');

    Route::get('domains', [DomainController::class, 'index'])->name('domains.index');
    Route::post('domains', [DomainController::class, 'store'])->name('domains.store');
    Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->whereNumber('domain')->name('domains.destroy');
});
