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
    /** @var array<string, array{title: string, description: string, milestone: string}> */
    public const MODULES = [
        'numbers' => [
            'title' => 'Numbers',
            'description' => 'Connect WhatsApp numbers by QR code or pairing code, watch their status live and set sending limits.',
            'milestone' => 'M2',
        ],
        'contacts' => [
            'title' => 'Contacts',
            'description' => 'Import contacts from CSV or Excel, organise them with tags and segments, and manage opt-outs.',
            'milestone' => 'M3',
        ],
        'campaigns' => [
            'title' => 'Campaigns',
            'description' => 'Send templates to an audience across several numbers with random delays, live progress and reports.',
            'milestone' => 'M5',
        ],
        'live-chat' => [
            'title' => 'Live Chat',
            'description' => 'A shared inbox for your team: assign chats, add notes and labels, and reply with quick replies.',
            'milestone' => 'M6',
        ],
        'automation' => [
            'title' => 'Automation',
            'description' => 'Greeting and away messages, keyword replies and opt-out keywords.',
            'milestone' => 'M6',
        ],
        'developer' => [
            'title' => 'Developer',
            'description' => 'API keys, signed webhooks and the REST API documentation.',
            'milestone' => 'M7b',
        ],
        'billing' => [
            'title' => 'Billing',
            'description' => 'Your plan and usage, wallet, invoices and payments by UPI, bank transfer or Razorpay.',
            'milestone' => 'M7',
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
