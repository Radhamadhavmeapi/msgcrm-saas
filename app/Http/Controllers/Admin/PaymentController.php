<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings\Settings;
use Inertia\Inertia;
use Inertia\Response;

/** Payments arrive in M7; this page shows which methods are configured. */
class PaymentController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/payments', [
            'methods' => [
                ['key' => 'razorpay', 'enabled' => (bool) Settings::get('payments.razorpay.enabled'), 'configured' => (bool) Settings::get('payments.razorpay.key_id')],
                ['key' => 'upi', 'enabled' => (bool) Settings::get('payments.upi.enabled'), 'configured' => (bool) Settings::get('payments.upi.vpa')],
                ['key' => 'bank', 'enabled' => (bool) Settings::get('payments.bank.enabled'), 'configured' => (bool) Settings::get('payments.bank.ifsc')],
                ['key' => 'manual', 'enabled' => (bool) Settings::get('payments.manual.enabled'), 'configured' => true],
            ],
        ]);
    }
}
