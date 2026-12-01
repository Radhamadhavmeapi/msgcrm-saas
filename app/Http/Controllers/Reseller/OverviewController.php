<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Reseller;
use App\Models\Workspace;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Reseller $reseller): Response
    {
        $workspaces = $reseller->workspaces();

        return Inertia::render('reseller/overview', [
            'reseller' => $reseller->only(['name', 'slug', 'max_workspaces', 'max_numbers', 'monthly_message_pool', 'credits']),
            'stats' => [
                'customers' => (clone $workspaces)->count(),
                'active' => (clone $workspaces)->where('status', Workspace::STATUS_ACTIVE)->count(),
                'suspended' => (clone $workspaces)->where('status', Workspace::STATUS_SUSPENDED)->count(),
                'domains' => $reseller->domains()->count(),
            ],
        ]);
    }
}
