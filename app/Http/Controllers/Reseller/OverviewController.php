<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\WaNumber;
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
            'revenue' => [
                // Payments the reseller collected itself (plans and add-ons; wallet top-ups are advances).
                'month' => (float) Payment::withoutGlobalScopes()->where('reseller_id', $reseller->id)->where('collected_by_reseller', true)->where('status', 'approved')->where('purpose', '!=', 'wallet')->where('reviewed_at', '>=', now()->startOfMonth())->sum('total'),
                'to_review' => Payment::withoutGlobalScopes()->where('reseller_id', $reseller->id)->where('collected_by_reseller', true)->where('status', 'review')->count(),
                'months' => collect(range(5, 0))->map(fn ($i) => [
                    'month' => now()->subMonths($i)->format('M'),
                    'total' => (float) Payment::withoutGlobalScopes()->where('reseller_id', $reseller->id)->where('collected_by_reseller', true)->where('status', 'approved')->where('purpose', '!=', 'wallet')
                        ->whereBetween('reviewed_at', [now()->subMonths($i)->startOfMonth(), now()->subMonths($i)->endOfMonth()])->sum('total'),
                ])->all(),
            ],
            'usage' => [
                'messages' => Message::withoutGlobalScopes()->whereIn('workspace_id', (clone $workspaces)->select('id'))->where('direction', 'out')->where('created_at', '>=', now()->startOfMonth())->count(),
                'numbers' => WaNumber::withoutGlobalScopes()->whereIn('workspace_id', (clone $workspaces)->select('id'))->count(),
                'expiring' => (clone $workspaces)->whereBetween('plan_expires_at', [now(), now()->addDays(7)])->count(),
                'paused' => (clone $workspaces)->whereNotNull('plan_expires_at')->where('plan_expires_at', '<', now())->get()->filter->sendingPaused()->count(),
            ],
        ]);
    }
}
