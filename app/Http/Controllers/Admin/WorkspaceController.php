<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $status = $request->query('status');

        return Inertia::render('admin/workspaces/index', [
            'workspaces' => Workspace::query()
                ->with(['owner:id,name,email', 'reseller:id,name'])
                ->withCount('users')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$search}%"))))
                ->when(in_array($status, [Workspace::STATUS_ACTIVE, Workspace::STATUS_SUSPENDED], true), fn ($q) => $q->where('status', $status))
                ->latest()
                ->paginate(25)->withQueryString()
                ->through(fn (Workspace $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'owner' => $w->owner?->only(['id', 'name', 'email']),
                    'reseller' => $w->reseller?->name,
                    'members' => $w->users_count,
                    'status' => $w->status,
                    'created_at' => $w->created_at->toIso8601String(),
                ]),
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function suspend(Workspace $workspace): RedirectResponse
    {
        $workspace->update(['status' => Workspace::STATUS_SUSPENDED]);
        Audit::log('workspace.suspended', $workspace, ['name' => $workspace->name], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast(__('Workspace suspended.'));

        return back();
    }

    public function activate(Workspace $workspace): RedirectResponse
    {
        $workspace->update(['status' => Workspace::STATUS_ACTIVE]);
        Audit::log('workspace.activated', $workspace, ['name' => $workspace->name], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast(__('Workspace reactivated.'));

        return back();
    }
}
