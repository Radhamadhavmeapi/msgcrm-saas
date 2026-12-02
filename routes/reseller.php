<?php

use App\Http\Controllers\Reseller\BrandingController;
use App\Http\Controllers\Reseller\CustomerController;
use App\Http\Controllers\Reseller\DomainController;
use App\Http\Controllers\Reseller\OverviewController;
use App\Http\Controllers\Reseller\PaymentController;
use App\Http\Controllers\Reseller\PlanController;
use Illuminate\Support\Facades\Route;

// Reseller panel (PLAN §6). EnsureReseller binds the signed-in owner's Reseller, which every
// controller receives by type-hint; there is no {reseller} route parameter to tamper with.
Route::middleware(['auth', 'verified', 'reseller'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::post('customers/bulk', [CustomerController::class, 'bulk'])->name('customers.bulk');
    Route::patch('customers/{customer}/plan', [CustomerController::class, 'updatePlan'])->whereNumber('customer')->name('customers.plan');
    Route::post('customers/{customer}/suspend', [CustomerController::class, 'suspend'])->whereNumber('customer')->name('customers.suspend');
    Route::post('customers/{customer}/activate', [CustomerController::class, 'activate'])->whereNumber('customer')->name('customers.activate');

    Route::get('tickets', [\App\Http\Controllers\Reseller\TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [\App\Http\Controllers\Reseller\TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('tickets/{ticket}/reply', [\App\Http\Controllers\Reseller\TicketController::class, 'reply'])->whereNumber('ticket')->name('tickets.reply');
    Route::post('tickets/{ticket}/status', [\App\Http\Controllers\Reseller\TicketController::class, 'status'])->whereNumber('ticket')->name('tickets.status');
    Route::post('tickets/{ticket}/escalate', [\App\Http\Controllers\Reseller\TicketController::class, 'escalate'])->whereNumber('ticket')->name('tickets.escalate');
    Route::get('tickets/{ticket}/messages/{message}/files/{index}', [\App\Http\Controllers\Reseller\TicketController::class, 'file'])->whereNumber(['ticket', 'message', 'index'])->name('tickets.file');

    Route::post('canned-replies', [\App\Http\Controllers\Reseller\TicketController::class, 'storeCanned'])->name('canned-replies.store');
    Route::delete('canned-replies/{reply}', [\App\Http\Controllers\Reseller\TicketController::class, 'destroyCanned'])->whereNumber('reply')->name('canned-replies.destroy');

    Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
    Route::post('branding', [BrandingController::class, 'update'])->name('branding.update');

    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('plans/{plan}', [PlanController::class, 'store'])->whereNumber('plan')->name('plans.update');
    Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->whereNumber('plan')->name('plans.destroy');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::put('payments/settings', [PaymentController::class, 'settings'])->name('payments.settings');
    Route::post('payments/manual', [PaymentController::class, 'manual'])->name('payments.manual');
    Route::post('payments/{payment}/approve', [PaymentController::class, 'approve'])->whereNumber('payment')->name('payments.approve');
    Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->whereNumber('payment')->name('payments.reject');
    Route::get('payments/{payment}/proof', [PaymentController::class, 'proof'])->whereNumber('payment')->name('payments.proof');
    Route::get('invoices/{invoice}', [PaymentController::class, 'invoice'])->whereNumber('invoice')->name('invoices.pdf');

    Route::get('domains', [DomainController::class, 'index'])->name('domains.index');
    Route::post('domains/{domain}/verify', [DomainController::class, 'verify'])->whereNumber('domain')->middleware('throttle:10,1')->name('domains.verify');
    Route::post('domains', [DomainController::class, 'store'])->name('domains.store');
    Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->whereNumber('domain')->name('domains.destroy');
});
