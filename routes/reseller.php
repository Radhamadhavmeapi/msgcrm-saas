<?php

use App\Http\Controllers\Reseller\BrandingController;
use App\Http\Controllers\Reseller\CustomerController;
use App\Http\Controllers\Reseller\DomainController;
use App\Http\Controllers\Reseller\OverviewController;
use App\Http\Controllers\Reseller\PaymentController;
use App\Http\Controllers\Reseller\PlanController;
use App\Http\Controllers\Reseller\ProgrammeController;
use App\Http\Controllers\Reseller\TicketController;
use Illuminate\Support\Facades\Route;

// Reseller panel (PLAN §6). EnsureReseller binds the signed-in owner's Reseller, which every
// controller receives by type-hint; there is no {reseller} route parameter to tamper with.
Route::middleware(['auth', 'verified', 'reseller'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');

    // Partner programme (App\Support\Partners).
    Route::get('programme', [ProgrammeController::class, 'index'])->name('programme');
    Route::post('programme/plan', [ProgrammeController::class, 'changePlan'])->name('programme.plan');
    Route::post('programme/interval', [ProgrammeController::class, 'interval'])->name('programme.interval');
    Route::post('programme/addons', [ProgrammeController::class, 'buyAddon'])->middleware('throttle:30,1')->name('programme.addons');
    Route::post('programme/payouts', [ProgrammeController::class, 'requestPayout'])->middleware('throttle:5,1')->name('programme.payouts');
    Route::post('programme/customers/{customer}/tier', [ProgrammeController::class, 'customerTier'])->whereNumber('customer')->name('programme.customer-tier');
    Route::post('programme/customers/{customer}/renew', [ProgrammeController::class, 'customerRenew'])->whereNumber('customer')->name('programme.customer-renew');
    Route::post('programme/customers/{customer}/charge', [ProgrammeController::class, 'customerCharge'])->whereNumber('customer')->name('programme.customer-charge');
    Route::get('agreement', [ProgrammeController::class, 'agreement'])->name('agreement');
    Route::post('agreement', [ProgrammeController::class, 'acceptAgreement'])->name('agreement.accept');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::post('customers/bulk', [CustomerController::class, 'bulk'])->name('customers.bulk');
    Route::patch('customers/{customer}/plan', [CustomerController::class, 'updatePlan'])->whereNumber('customer')->name('customers.plan');
    Route::post('customers/{customer}/suspend', [CustomerController::class, 'suspend'])->whereNumber('customer')->name('customers.suspend');
    Route::post('customers/{customer}/activate', [CustomerController::class, 'activate'])->whereNumber('customer')->name('customers.activate');

    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->whereNumber('ticket')->name('tickets.reply');
    Route::post('tickets/{ticket}/status', [TicketController::class, 'status'])->whereNumber('ticket')->name('tickets.status');
    Route::post('tickets/{ticket}/escalate', [TicketController::class, 'escalate'])->whereNumber('ticket')->name('tickets.escalate');
    Route::get('tickets/{ticket}/messages/{message}/files/{index}', [TicketController::class, 'file'])->whereNumber(['ticket', 'message', 'index'])->name('tickets.file');

    Route::post('canned-replies', [TicketController::class, 'storeCanned'])->name('canned-replies.store');
    Route::delete('canned-replies/{reply}', [TicketController::class, 'destroyCanned'])->whereNumber('reply')->name('canned-replies.destroy');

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
