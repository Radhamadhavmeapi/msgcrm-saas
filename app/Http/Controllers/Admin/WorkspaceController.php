<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\SendingSafetyController;
use App\Models\AdminNote;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Plan;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Admin\Admin360;
use App\Support\Alerts\Watchdog;
use App\Support\Audit;
use App\Support\Billing\Expiry;
use App\Support\Notify;
use App\Support\Numbers\NumberSafety;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
                ->with(['owner:id,name,email', 'reseller:id,name', 'plan:id,name'])
                ->withCount(['users', 'numbers' => fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')])
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$search}%"))))
                ->when(in_array($status, [Workspace::STATUS_ACTIVE, Workspace::STATUS_SUSPENDED], true), fn ($q) => $q->where('status', $status))
                ->when($status === 'expiring', fn ($q) => $q->whereBetween('plan_expires_at', [now(), now('Asia/Kolkata')->addDays(7)->endOfDay()]))
                ->when($status === 'expired', fn ($q) => $q->where('plan_expires_at', '<', now()))
                ->latest()
                ->paginate(25)->withQueryString()
                ->through(fn (Workspace $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'owner' => $w->owner?->only(['id', 'name', 'email']),
                    'reseller' => $w->reseller?->name,
                    'members' => $w->users_count,
                    'numbers' => $w->numbers_count,
                    'plan' => $w->plan?->name,
                    'plan_expires_at' => $w->plan_expires_at?->toIso8601String(),
                    'days_left' => Expiry::daysLeft($w->plan_expires_at),
                    'billing' => $w->billingState(),
                    'sending' => $w->sendingBlock(),
                    'status' => $w->status,
                    'created_at' => $w->created_at->toIso8601String(),
                ]),
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'all' => Workspace::count(),
                'active' => Workspace::where('status', Workspace::STATUS_ACTIVE)->count(),
                'suspended' => Workspace::where('status', Workspace::STATUS_SUSPENDED)->count(),
                'expiring' => Workspace::whereBetween('plan_expires_at', [now(), now('Asia/Kolkata')->addDays(7)->endOfDay()])->count(),
                'expired' => Workspace::where('plan_expires_at', '<', now())->count(),
            ],
        ]);
    }

    /** Workspace 360°: members, numbers, usage vs limits, campaigns, billing, wallet, add-ons, overrides. */
    public function show(Request $request, Workspace $workspace): Response
    {
        $workspace->load(['owner:id,name,email', 'reseller:id,name', 'plan', 'users']);
        $ids = collect([$workspace->id]);
        $wallet = Wallet::where('workspace_id', $workspace->id)->first();

        // "target", not "workspace": that name is a shared prop (the admin's own current workspace).
        return Inertia::render('admin/workspaces/show', [
            'target' => [
                ...$workspace->only(['id', 'name', 'status', 'timezone', 'plan_id', 'throttle_per_hour', 'sending_suspended_reason']),
                'owner' => $workspace->owner?->only(['id', 'name', 'email']), 'reseller' => $workspace->reseller?->only(['id', 'name']),
                'plan' => $workspace->plan?->only(['id', 'name', 'price', 'interval']), 'plan_expires_at' => $workspace->plan_expires_at?->toIso8601String(),
                'billing' => $workspace->billingState(), 'grace_ends_at' => $workspace->graceEndsAt()?->toIso8601String(),
                'sending_block' => $workspace->sendingBlock(), 'sending_suspended_at' => $workspace->sending_suspended_at?->toIso8601String(),
                'created_at' => $workspace->created_at?->toIso8601String(),
                'addons' => $workspace->addons ?? [],
                'overrides' => ['features' => (object) ($workspace->feature_overrides['features'] ?? []), 'limits' => (object) ($workspace->feature_overrides['limits'] ?? [])],
            ],
            'members' => $workspace->users->map(fn (User $u) => [...$u->only(['id', 'name', 'email']), 'role' => $u->pivot->role, 'suspended' => $u->isSuspended()]),
            'numbers' => Admin360::numbers($ids),
            'usage' => Admin360::usage($workspace),
            'campaigns' => Campaign::withoutGlobalScopes()->where('workspace_id', $workspace->id)->latest('id')->limit(15)->get(['id', 'name', 'status', 'status_reason', 'created_at', 'started_at'])
                ->map(fn (Campaign $c) => [...$c->only(['id', 'name', 'status', 'status_reason']), 'created_at' => $c->created_at?->toIso8601String()]),
            'payments' => Admin360::payments($ids),
            'invoices' => Admin360::invoices($ids),
            'wallet' => ['balance' => (float) ($wallet->balance ?? 0), 'ledger' => $wallet ? WalletTransaction::where('wallet_id', $wallet->id)->with('creator:id,name')->latest('id')->limit(30)->get()
                ->map(fn (WalletTransaction $t) => [...$t->only(['id', 'type', 'description', 'reference']), 'amount' => (float) $t->amount, 'balance_after' => (float) $t->balance_after, 'by' => $t->creator?->name, 'created_at' => $t->created_at?->toIso8601String()]) : []],
            'notes' => Admin360::notes($workspace),
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
            'featureList' => Plan::FEATURES,
            'planFeatures' => $workspace->plan?->features ?? null,
            'limitList' => Workspace::OVERRIDABLE_LIMITS,
            'planLimits' => collect(Workspace::OVERRIDABLE_LIMITS)->mapWithKeys(fn ($k) => [$k => $workspace->plan?->{$k}]),
            'activity' => AuditLog::with('actor:id,name,email')->where('workspace_id', $workspace->id)->latest('id')->limit(25)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
            // Sending safety: what the owner changed from the recommendation, and the history of it.
            'sendingSafety' => [
                'workspace' => NumberSafety::workspaceOverrides($workspace),
                'risk' => NumberSafety::risk(NumberSafety::workspaceOverrides($workspace), SendingSafetyController::recommendedFor($workspace))['level'],
                'numbers' => WaNumber::withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNotNull('safety_settings')->get()
                    ->map(fn (WaNumber $n) => ['id' => $n->id, 'label' => Watchdog::numberLabel($n), 'values' => NumberSafety::numberOverrides($n), 'risk' => NumberSafety::risk(NumberSafety::numberOverrides($n), NumberSafety::recommended($n))['level']])->values(),
                'history' => AuditLog::with('actor:id,name,email')->where('workspace_id', $workspace->id)
                    ->whereIn('action', ['workspace.sending_safety_updated', 'number.sending_safety_updated', 'number.safety_paused', 'number.safety_resumed', 'number.safety_warned'])
                    ->latest('id')->limit(30)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
            ],
        ]);
    }

    /** Enable / disable a feature or raise / lower a limit for this workspace only. */
    public function overrides(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'features' => ['array'], 'features.*' => ['nullable', 'boolean'],
            'limits' => ['array'], 'limits.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'unlimited' => ['array'], 'unlimited.*' => ['string', Rule::in(Workspace::OVERRIDABLE_LIMITS)],
        ]);
        $features = collect($data['features'] ?? [])->only(Plan::FEATURES)->filter(fn ($v) => $v !== null)->map(fn ($v) => (bool) $v)->all();
        $limits = collect($data['limits'] ?? [])->only(Workspace::OVERRIDABLE_LIMITS)->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v) => (int) $v)->all();
        foreach ($data['unlimited'] ?? [] as $k) {
            $limits[$k] = null;
        }
        $before = $workspace->feature_overrides;
        $workspace->forceFill(['feature_overrides' => $features || $limits ? array_filter(['features' => $features, 'limits' => $limits]) : null])->save();
        Audit::log('admin.workspace_overrides', $workspace, ['before' => $before, 'after' => $workspace->feature_overrides], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast(__('Overrides saved for this workspace.'));

        return back();
    }

    /** Suspend sending only (everything else keeps working), or resume. */
    public function sending(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['suspend', 'resume'])], 'reason' => ['nullable', 'required_if:action,suspend', 'string', 'max:200']]);
        $suspend = $data['action'] === 'suspend';
        $workspace->forceFill(['sending_suspended_at' => $suspend ? now() : null, 'sending_suspended_reason' => $suspend ? $data['reason'] : null])->save();
        Audit::log($suspend ? 'admin.sending_suspended' : 'admin.sending_resumed', $workspace, ['reason' => $data['reason'] ?? null], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        if ($suspend) {
            Notify::managers($workspace, 'account', fn () => [__('Sending is suspended'), __('The platform suspended sending for :ws: :reason. Contact support to resolve it.', ['ws' => $workspace->name, 'reason' => $data['reason']])], '/support');
        }
        $this->toast($suspend ? __('Sending suspended. Everything else keeps working.') : __('Sending resumed.'));

        return back();
    }

    /** Abuse throttle: max messages per hour for the whole workspace (empty = off). */
    public function throttle(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate(['per_hour' => ['nullable', 'integer', 'min:1', 'max:100000'], 'reason' => ['nullable', 'string', 'max:200']]);
        $workspace->forceFill(['throttle_per_hour' => $data['per_hour'] ?? null])->save();
        Audit::log('admin.workspace_throttled', $workspace, ['per_hour' => $workspace->throttle_per_hour, 'reason' => $data['reason'] ?? null], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast($workspace->throttle_per_hour ? __('Throttled to :n messages per hour.', ['n' => $workspace->throttle_per_hour]) : __('Throttle removed.'));

        return back();
    }

    /** Wallet adjustment (credit or debit) with a reason, audit-logged. */
    public function wallet(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['credit', 'debit'])], 'amount' => ['required', 'numeric', 'min:1', 'max:1000000'], 'reason' => ['required', 'string', 'min:3', 'max:200']]);
        try {
            $tx = Wallet::for($workspace)->post($data['type'], (float) $data['amount'], $data['reason'], $request->user(), 'admin');
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => __('The wallet does not have enough balance for this debit.')]);
        }
        Audit::log('admin.wallet_'.$data['type'], $workspace, ['amount' => $tx->amount, 'balance_after' => $tx->balance_after, 'reason' => $data['reason']], workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast(__('Wallet :type of ₹:amount. New balance ₹:balance.', ['type' => __($data['type']), 'amount' => $tx->amount, 'balance' => $tx->balance_after]));

        return back();
    }

    public function storeNote(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'pinned' => ['boolean']]);
        Admin360::addNote($workspace, $request->user(), $data['body'], (bool) ($data['pinned'] ?? false));
        Audit::log('admin.note_added', $workspace, workspaceId: $workspace->id);

        return back();
    }

    public function destroyNote(Workspace $workspace, AdminNote $note): RedirectResponse
    {
        abort_unless($note->notable_type === $workspace->getMorphClass() && (int) $note->notable_id === $workspace->id, 404);
        $note->delete();
        Audit::log('admin.note_deleted', $workspace, workspaceId: $workspace->id);

        return back();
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
