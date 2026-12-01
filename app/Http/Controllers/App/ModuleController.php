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
        'numbers' => [
            'title' => 'Numbers',
            'description' => 'Connect WhatsApp numbers by QR code or pairing code, watch their status live and set sending limits.',
            'milestone' => 'M2',
            'illustration' => 'numbers',
            'features' => [
                'Connect by QR code or 8-character pairing code',
                'Live status, last seen and connection health',
                'Hourly and daily sending caps per number',
                'Soft logout: sessions are archived, never lost',
            ],
        ],
        'contacts' => [
            'title' => 'Contacts',
            'description' => 'Import contacts from CSV or Excel, organise them with tags and segments, and manage opt-outs.',
            'milestone' => 'M3',
            'illustration' => 'contacts',
            'features' => [
                'Import 50,000+ rows from CSV or Excel with column mapping',
                'Automatic +91 / E.164 clean-up and duplicate removal',
                'Tags, custom fields and saved segments',
                'Opt-out list respected by every campaign',
            ],
        ],
        'campaigns' => [
            'title' => 'Campaigns',
            'description' => 'Send templates to an audience across several numbers with random delays, live progress and reports.',
            'milestone' => 'M5',
            'illustration' => 'campaigns',
            'features' => [
                'Send to an audience from several numbers at once',
                'Random delays and per-number caps to protect your numbers',
                'Live progress, pause, resume and retry failed',
                'Delivery and read reports with CSV export',
            ],
        ],
        'live-chat' => [
            'title' => 'Live Chat',
            'description' => 'A shared inbox for your team: assign chats, add notes and labels, and reply with quick replies.',
            'milestone' => 'M6',
            'illustration' => 'chat',
            'features' => [
                'One inbox for all your numbers',
                'Assign chats to agents, add notes and labels',
                'Quick replies and templates',
                'Real-time updates and unread counts',
            ],
        ],
        'automation' => [
            'title' => 'Automation',
            'description' => 'Greeting and away messages, keyword replies and opt-out keywords.',
            'milestone' => 'M6',
            'illustration' => 'automation',
            'features' => [
                'Greeting and away messages with business hours',
                'Keyword replies: exact, contains or starts-with',
                'STOP / UNSUBSCRIBE handled automatically',
                'AI replies and chatbot flows on the roadmap',
            ],
        ],
        'developer' => [
            'title' => 'Developer',
            'description' => 'API keys, signed webhooks and the REST API documentation.',
            'milestone' => 'M7b',
            'illustration' => 'developer',
            'features' => [
                'REST API with per-workspace API keys',
                'Signed webhooks with retries and a delivery log',
                'Idempotency keys and per-key rate limits',
                'Interactive OpenAPI documentation',
            ],
        ],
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
