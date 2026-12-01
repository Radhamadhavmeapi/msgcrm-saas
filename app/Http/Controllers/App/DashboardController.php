<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Support\DashboardStats;
use App\Support\Tenancy\CurrentWorkspace;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(CurrentWorkspace $current): Response
    {
        $workspace = $current->get();
        $stats = DashboardStats::for($workspace);

        return Inertia::render('dashboard', [
            ...$stats,
            'checklist' => [
                ['key' => 'connect_number', 'done' => $stats['kpis']['active_numbers']['value'] > 0, 'href' => '/numbers?connect=1'],
                ['key' => 'import_contacts', 'done' => false, 'href' => '/contacts'],
                ['key' => 'first_campaign', 'done' => false, 'href' => '/campaigns'],
            ],
        ]);
    }
}
