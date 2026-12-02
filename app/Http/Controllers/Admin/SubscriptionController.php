<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Subscriptions: every workspace's plan and where it stands (active, trial, past due, expired), with bulk extend / change plan. */
class SubscriptionController extends Controller
{
    public const STATES = ['active', 'trial', 'past_due', 'expired', 'none'];

    public static function scope(Builder $q, ?string $state): Builder
    {
        $paid = Payment::withoutGlobalScopes()->select('workspace_id')->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0);
        $grace = (int) (Settings::get('billing.grace_days') ?? 3);

        return match ($state) {
            'active' => $q->whereNotNull('plan_id')->where(fn ($w) => $w->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now()))->whereIn('id', $paid),
            'trial' => $q->whereNotNull('plan_expires_at')->where('plan_expires_at', '>', now())->whereNotIn('id', $paid),
            'past_due' => $q->whereBetween('plan_expires_at', [now()->subDays($grace), now()]),
            'expired' => $q->where('plan_expires_at', '<', now()->subDays($grace)),
            'none' => $q->where(fn ($w) => $w->whereNull('plan_id')->orWhere(fn ($x) => $x->whereNull('plan_expires_at')->whereNotIn('id', $paid))),
            default => $q,
        };
    }

    public function index(Request $request): Response
    {
        $state = in_array($request->query('state'), self::STATES, true) ? $request->query('state') : null;
        $search = trim((string) $request->query('search'));
        $plan = $request->integer('plan') ?: null;
        $sort = in_array($request->query('sort'), ['plan_expires_at', 'name', 'created_at'], true) ? $request->query('sort') : 'plan_expires_at';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $q = self::scope(Workspace::query()->with(['owner:id,name,email', 'plan:id,name,price,price_yearly,interval', 'reseller:id,name']), $state)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$search}%"))))
            ->when($plan, fn ($q) => $q->where('plan_id', $plan))
            ->orderByRaw("CASE WHEN {$sort} IS NULL THEN 1 ELSE 0 END")->orderBy($sort, $dir);
        $page = $q->paginate(50)->withQueryString();
        $lastPaid = Payment::withoutGlobalScopes()->whereIn('workspace_id', collect($page->items())->pluck('id'))->where('status', 'approved')->where('purpose', 'plan')
            ->orderBy('id')->get(['workspace_id', 'interval', 'total', 'reviewed_at', 'created_at'])->keyBy('workspace_id');

        return Inertia::render('admin/subscriptions', [
            'rows' => $page->through(function (Workspace $w) use ($lastPaid) {
                $p = $lastPaid[$w->id] ?? null;

                return [
                    'id' => $w->id, 'name' => $w->name, 'owner' => $w->owner?->only(['id', 'name', 'email']), 'reseller' => $w->reseller?->name,
                    'plan' => $w->plan?->only(['id', 'name']), 'interval' => $p?->interval, 'last_paid' => ($p?->reviewed_at ?? $p?->created_at)?->toIso8601String(),
                    'mrr' => $p ? round((float) $p->total / ($p->interval === 'year' ? 12 : 1), 2) : 0,
                    'expires_at' => $w->plan_expires_at?->toIso8601String(), 'state' => self::stateOf($w, $p !== null), 'status' => $w->status,
                ];
            }),
            'counts' => collect(self::STATES)->mapWithKeys(fn ($s) => [$s => self::scope(Workspace::query(), $s)->count()]),
            'filters' => ['state' => $state, 'search' => $search, 'plan' => $plan, 'sort' => $sort, 'dir' => $dir],
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
        ]);
    }

    public static function stateOf(Workspace $w, bool $paid): string
    {
        if (! $w->plan_id || (! $w->plan_expires_at && ! $paid)) {
            return 'none';
        }
        if (! $w->plan_expires_at || $w->plan_expires_at->isFuture()) {
            return $paid ? 'active' : 'trial';
        }

        return $w->billingState() === 'grace' ? 'past_due' : 'expired';
    }

    /** Bulk: extend by N days (from today if already expired) or move to another plan. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['extend', 'plan'])],
            'days' => ['required_if:action,extend', 'nullable', 'integer', 'min:1', 'max:3660'],
            'plan_id' => ['required_if:action,plan', 'nullable', 'integer', Rule::exists('plans', 'id')],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);
        $n = 0;
        foreach (Workspace::whereIn('id', $data['ids'])->get() as $w) {
            $before = ['plan_id' => $w->plan_id, 'plan_expires_at' => $w->plan_expires_at?->toDateString()];
            if ($data['action'] === 'extend') {
                $base = $w->plan_expires_at && $w->plan_expires_at->isFuture() ? $w->plan_expires_at : now();
                $w->forceFill(['plan_expires_at' => $base->copy()->addDays((int) $data['days'])->endOfDay()]);
            } else {
                $w->forceFill(['plan_id' => (int) $data['plan_id']]);
            }
            $w->save();
            Audit::log('admin.subscription_'.$data['action'], $w, ['before' => $before, 'after' => ['plan_id' => $w->plan_id, 'plan_expires_at' => $w->plan_expires_at?->toDateString()], 'reason' => $data['reason'], 'bulk' => count($data['ids'])], workspaceId: $w->id, resellerId: $w->reseller_id);
            $n++;
        }
        $this->toast($data['action'] === 'extend' ? trans_choice(':count subscription extended by :days days.|:count subscriptions extended by :days days.', $n, ['count' => $n, 'days' => $data['days']]) : trans_choice(':count workspace moved to the new plan.|:count workspaces moved to the new plan.', $n, ['count' => $n]));

        return back();
    }
}
