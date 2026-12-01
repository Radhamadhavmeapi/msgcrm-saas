<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Real numbers arrive with the modules (M2+); the layout and empty states are final.
        return Inertia::render('dashboard', [
            'stats' => [
                'messages_this_month' => 0,
                'message_limit' => null, // null = no plan limit yet ("Unlimited")
                'active_numbers' => 0,
                'contacts' => 0,
                'campaigns' => 0,
            ],
            'checklist' => [
                ['key' => 'connect_number', 'done' => false, 'href' => '/numbers'],
                ['key' => 'import_contacts', 'done' => false, 'href' => '/contacts'],
                ['key' => 'first_campaign', 'done' => false, 'href' => '/campaigns'],
            ],
        ]);
    }
}
