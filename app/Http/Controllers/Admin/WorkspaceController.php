<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            'counts' => [
                'all' => Workspace::count(),
                'active' => Workspace::where('status', Workspace::STATUS_ACTIVE)->count(),
                'suspended' => Workspace::where('status', Workspace::STATUS_SUSPENDED)->count(),
            ],
        ]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:suspend,activate'],
        ]);
        $status = $data['action'] === 'suspend' ? Workspace::STATUS_SUSPENDED : Workspace::STATUS_ACTIVE;

        $count = 0;
        Workspace::whereIn('id', $data['ids'])->where('status', '!=', $status)->each(function (Workspace $workspace) use ($status, &$count) {
            $workspace->update(['status' => $status]);
            Audit::log($status === Workspace::STATUS_SUSPENDED ? 'workspace.suspended' : 'workspace.activated', $workspace, ['name' => $workspace->name, 'bulk' => true], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
            $count++;
        });

        $this->toast(trans_choice(':count workspace updated.|:count workspaces updated.', $count, ['count' => $count]));

        return back();
    }

    /** Change a workspace's plan and expiry (Admin -> Users -> user -> workspaces). */
    public function updatePlan(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
            'plan_expires_at' => ['nullable', 'date'],
        ]);

        $before = ['plan_id' => $workspace->plan_id, 'plan_expires_at' => $workspace->plan_expires_at?->toDateString()];
        $workspace->forceFill([
            'plan_id' => $data['plan_id'] ?? null,
            'plan_expires_at' => isset($data['plan_expires_at']) ? now()->parse($data['plan_expires_at'])->endOfDay() : null,
        ])->save();

        Audit::log('admin.workspace_plan_changed', $workspace, ['before' => $before, 'after' => ['plan_id' => $workspace->plan_id, 'plan_expires_at' => $workspace->plan_expires_at?->toDateString()]], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast(__('Plan updated.'));

        return back();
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
