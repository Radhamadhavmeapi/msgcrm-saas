<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('admin/overview', [
            'stats' => [
                'users' => User::count(),
                'users_new_7d' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'workspaces' => Workspace::count(),
                'workspaces_suspended' => Workspace::where('status', Workspace::STATUS_SUSPENDED)->count(),
                'resellers' => Reseller::count(),
                'users_suspended' => User::whereNotNull('suspended_at')->count(),
            ],
            'recentAudit' => AuditLog::with('actor:id,name,email')->latest('id')->limit(8)->get()
                ->map(fn (AuditLog $l) => AuditLogController::present($l)),
            'twoFactorMissing' => $request->user()->two_factor_confirmed_at === null,
        ]);
    }
}
