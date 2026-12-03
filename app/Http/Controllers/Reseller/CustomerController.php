<?php

namespace App\Http\Controllers\Reseller;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Partners\Partners;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A reseller's customers are the workspaces carrying its reseller_id. Every query starts from
 * $reseller->workspaces(), so another reseller's customers are never visible (404).
 */
class CustomerController extends Controller
{
    use PasswordValidationRules;

    public function index(Request $request, Reseller $reseller): Response
    {
        $search = trim((string) $request->query('search'));
        $status = $request->query('status');

        $customers = $reseller->workspaces()
            ->with('owner:id,name,email', 'plan:id,name')
            ->withCount('users')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))))
            ->when(in_array($status, [Workspace::STATUS_ACTIVE, Workspace::STATUS_SUSPENDED], true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Workspace $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'owner' => $w->owner?->only(['name', 'email']),
                'members' => $w->users_count,
                'status' => $w->status,
                'plan' => $w->plan?->only(['id', 'name']),
                'plan_expires_at' => $w->plan_expires_at?->toDateString(),
                'billing_state' => $w->billingState(),
                'created_at' => $w->created_at->toIso8601String(),
            ]);

        return Inertia::render('reseller/customers/index', [
            'customers' => $customers,
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'all' => $reseller->workspaces()->count(),
                'active' => $reseller->workspaces()->where('status', Workspace::STATUS_ACTIVE)->count(),
                'suspended' => $reseller->workspaces()->where('status', Workspace::STATUS_SUSPENDED)->count(),
            ],
            'canAdd' => $reseller->canAddWorkspace(),
            'limit' => $reseller->max_workspaces,
            'plans' => Plan::where('reseller_id', $reseller->id)->orderBy('sort')->get(['id', 'name']),
        ]);
    }

    public function create(Reseller $reseller): Response
    {
        return Inertia::render('reseller/customers/create', [
            'canAdd' => $reseller->canAddWorkspace(),
            'partner' => [
                'is_partner' => $reseller->isPartner(),
                'monthly' => $reseller->partnerPlan?->wholesale_starter_month !== null,
                'interval' => $reseller->wholesale_interval,
                'trials' => ['active' => Partners::activeTrials($reseller), 'max' => (int) (Settings::get('partners.max_trials') ?? 10)],
                'included_left' => max(0, $reseller->included_accounts_total - $reseller->included_accounts_used),
            ],
        ]);
    }

    public function store(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'workspace_name' => ['required', 'string', 'max:100'],
            'password' => ['nullable', ...array_filter($this->passwordRules(), fn ($r) => $r !== 'required')],
            // Partner programme: charge the wholesale price now (included accounts first) or start a free trial.
            'billing' => ['nullable', Rule::in(['charge', 'trial'])],
            'tier' => ['nullable', Rule::in(['starter', 'premium'])],
            'interval' => ['nullable', Rule::in(['year', 'month'])],
        ]);

        abort_if($reseller->isPartner() && $reseller->partnerPlan?->type === 'referral', 403, __('Referral partners refer customers with their link instead.'));
        if ($reseller->isPartner() && ($data['billing'] ?? 'charge') === 'trial' && Partners::activeTrials($reseller) >= (int) (Settings::get('partners.max_trials') ?? 10)) {
            return back()->withErrors(['billing' => __('You already have :n customer trials running. Convert or end one first.', ['n' => Settings::get('partners.max_trials') ?? 10])]);
        }

        if (! $reseller->canAddWorkspace()) {
            return back()->withErrors(['workspace_name' => __('You have reached your customer limit (:limit).', ['limit' => $reseller->max_workspaces])]);
        }

        $sendLink = empty($data['password'] ?? null);

        $user = DB::transaction(function () use ($data, $reseller) {
            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => ($data['password'] ?? null) ?: Str::password(32),
            ]);
            // The reseller vouches for the address; the customer sets a password from the emailed link.
            $user->forceFill(['reseller_id' => $reseller->id, 'email_verified_at' => now()])->save();

            $workspace = Workspace::createFor($user, $data['workspace_name'], $reseller->id);
            $user->switchWorkspace($workspace);

            return $user;
        });

        if ($reseller->isPartner()) {
            $ws = $user->currentWorkspace;
            ($data['billing'] ?? 'charge') === 'trial'
                ? Partners::startTrial($reseller, $ws, $data['tier'] ?? 'starter')
                : Partners::chargeCustomer($reseller, $ws, $data['tier'] ?? 'starter', $data['interval'] ?? $reseller->wholesale_interval ?? 'year');
        }

        Audit::log('reseller.customer_created', $user->currentWorkspace, ['email' => $user->email], workspaceId: $user->current_workspace_id, resellerId: $reseller->id);

        if ($sendLink) {
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        $this->toast($sendLink
            ? __('Customer created. We emailed :email a link to set their password.', ['email' => $user->email])
            : __('Customer created.'));

        return redirect()->route('reseller.customers.index');
    }

    /** Put a customer on one of the reseller's plans (or none) with an expiry date. */
    public function updatePlan(Request $request, Reseller $reseller, int $customer): RedirectResponse
    {
        $workspace = $reseller->workspaces()->findOrFail($customer);
        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('reseller_id', $reseller->id)],
            'plan_expires_at' => ['nullable', 'date', 'after:today'],
        ]);
        $before = ['plan_id' => $workspace->plan_id, 'plan_expires_at' => $workspace->plan_expires_at?->toDateString()];
        $workspace->forceFill([
            'plan_id' => $data['plan_id'] ?? null,
            'plan_expires_at' => ! empty($data['plan_expires_at']) ? now()->parse($data['plan_expires_at'])->endOfDay() : null,
            'renewal_stage' => null,
        ])->save();
        Audit::log('reseller.customer_plan_changed', $workspace, ['before' => $before, 'after' => $data], workspaceId: $workspace->id, resellerId: $reseller->id);
        $this->toast(__('Plan updated.'));

        return back();
    }

    public function suspend(Reseller $reseller, int $customer): RedirectResponse
    {
        $workspace = $reseller->workspaces()->findOrFail($customer);
        $workspace->update(['status' => Workspace::STATUS_SUSPENDED]);
        Audit::log('reseller.customer_suspended', $workspace, ['name' => $workspace->name], workspaceId: $workspace->id, resellerId: $reseller->id);

        $this->toast(__('Customer suspended.'));

        return back();
    }

    public function activate(Reseller $reseller, int $customer): RedirectResponse
    {
        $workspace = $reseller->workspaces()->findOrFail($customer);
        $workspace->update(['status' => Workspace::STATUS_ACTIVE]);
        Audit::log('reseller.customer_activated', $workspace, ['name' => $workspace->name], workspaceId: $workspace->id, resellerId: $reseller->id);

        $this->toast(__('Customer reactivated.'));

        return back();
    }

    public function bulk(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:suspend,activate'],
        ]);
        $status = $data['action'] === 'suspend' ? Workspace::STATUS_SUSPENDED : Workspace::STATUS_ACTIVE;

        // Scoped to this reseller: other resellers' ids are silently ignored.
        $count = 0;
        $reseller->workspaces()->whereIn('id', $data['ids'])->where('status', '!=', $status)->get()
            ->each(function (Workspace $workspace) use ($status, $reseller, &$count) {
                $workspace->update(['status' => $status]);
                Audit::log($status === Workspace::STATUS_SUSPENDED ? 'reseller.customer_suspended' : 'reseller.customer_activated', $workspace, ['name' => $workspace->name, 'bulk' => true], workspaceId: $workspace->id, resellerId: $reseller->id);
                $count++;
            });

        $this->toast(trans_choice(':count customer updated.|:count customers updated.', $count, ['count' => $count]));

        return back();
    }
}
