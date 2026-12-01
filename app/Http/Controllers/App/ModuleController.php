<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Placeholder pages for modules that land in later milestones (see docs/PLAN.md §9).
 */
class ModuleController extends Controller
{
    /** @var array<string, array{title: string, description: string, milestone: string, illustration: string, features: list<string>}> */
    public const MODULES = [
        'billing' => [
            'title' => 'Billing',
            'description' => 'Your plan and usage, wallet, invoices and payments by UPI, bank transfer or Razorpay.',
            'milestone' => 'M7',
            'illustration' => 'billing',
            'features' => [
                'Plans with clear limits and live usage',
                'Pay by UPI, bank transfer or Razorpay',
                'Wallet top-ups, coupons and GST invoices',
                'Renewal reminders before anything stops',
            ],
        ],
    ];

    public function show(string $module): Response
    {
        abort_unless(isset(self::MODULES[$module]), 404);

        return Inertia::render('module-placeholder', [
            'module' => $module,
            ...self::MODULES[$module],
        ]);
    }
}
