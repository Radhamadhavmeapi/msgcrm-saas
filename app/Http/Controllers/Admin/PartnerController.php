<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\MarketingLead;
use App\Models\PartnerAddonTask;
use App\Models\PartnerCharge;
use App\Models\PartnerPayout;
use App\Models\PartnerPlan;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Partners\Capacity;
use App\Support\Partners\Partners;
use App\Support\Partners\Referrals;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Partners: partners, applications (from the website), payouts, add-on fulfilment, capacity. */
class PartnerController extends Controller
{
    public const TABS = ['partners', 'applications', 'payouts', 'tasks', 'capacity'];

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'partners';
        $plan = $request->query('plan');
        $status = $request->query('status');

        $partners = Reseller::with('partnerPlan:id,slug,name', 'owner:id,name,email')
            ->when($plan, fn ($q) => $plan === 'legacy' ? $q->whereNull('partner_plan_id') : $q->whereHas('partnerPlan', fn ($p) => $p->where('slug', $plan)))
            ->when($status, fn ($q) => $q->where('partner_status', $status))
            ->orderBy('name')->get()
            ->map(fn (Reseller $r) => [
                'id' => $r->id, 'name' => $r->name, 'slug' => $r->slug, 'status' => $r->status, 'partner_status' => $r->partner_status,
                'plan' => $r->partnerPlan?->only(['id', 'slug', 'name']), 'owner' => $r->owner?->only(['name', 'email']),
                'term_ends_at' => $r->partner_term_ends_at?->toIso8601String(), 'included' => [$r->included_accounts_used, $r->included_accounts_total],
                'live_paid' => Partners::livePaidCount($r), 'customers' => Partners::customers($r)->count(),
                'unpaid' => (float) PartnerCharge::where('reseller_id', $r->id)->where('status', 'pending')->sum('amount'),
                'balance' => (float) $r->commission_balance, 'conditions_waived' => $r->conditions_waived, 'warning_reason' => $r->warning_reason,
                'domain_sleeping' => $r->domain_sleeping_at !== null,
            ]);

        $detail = null;
        if ($id = (int) $request->query('partner')) {
            $r = Reseller::with('partnerPlan')->find($id);
            $detail = $r ? [
                'id' => $r->id, 'name' => $r->name, 'referral_code' => $r->referral_code, 'fallback_url' => Partners::fallbackUrl($r),
                'agreement' => [$r->agreement_version, $r->agreement_accepted_at?->toIso8601String()],
                'charges' => PartnerCharge::where('reseller_id', $r->id)->latest('id')->limit(100)->get(['id', 'kind', 'description', 'amount', 'discount_pct', 'status', 'due_at', 'paid_at', 'payment_id']),
                'ledger' => ResellerLedgerEntry::where('reseller_id', $r->id)->latest('id')->limit(100)->get(['id', 'type', 'amount', 'balance_after', 'description', 'created_at']),
                'invoices' => Invoice::withoutGlobalScopes()->whereIn('payment_id', Payment::withoutGlobalScopes()->where('purpose', 'partner')
                    ->whereIn('id', PartnerCharge::where('reseller_id', $r->id)->whereNotNull('payment_id')->select('payment_id'))->select('id'))->latest('id')->get(['id', 'number', 'total', 'created_at']),
            ] : null;
        }

        return Inertia::render('admin/partners', [
            'tab' => $tab,
            'filters' => ['plan' => $plan, 'status' => $status],
            'partners' => $partners,
            'detail' => $detail,
            'plans' => PartnerPlan::orderBy('sort')->get(['id', 'slug', 'name', 'is_active']),
            'applications' => MarketingLead::where('form', 'partner')->whereNotNull('application_status')->latest('id')->limit(200)->get()
                ->map(fn (MarketingLead $l) => [...$l->only(['id', 'name', 'email', 'agency_name', 'business_name', 'website', 'city', 'clients_count', 'services', 'partner_plan', 'application_status', 'application_note', 'is_test', 'reseller_id']),
                    'phone' => '+'.$l->phone, 'created_at' => $l->created_at?->toIso8601String()]),
            'payouts' => PartnerPayout::with('reseller:id,name')->latest('id')->limit(200)->get()->map(fn (PartnerPayout $p) => [
                ...$p->only(['id', 'amount', 'method', 'status', 'reference', 'note']), 'details' => $p->details, 'partner' => $p->reseller?->name, 'created_at' => $p->created_at?->toIso8601String()]),
            'tasks' => PartnerAddonTask::with('reseller:id,name', 'charge:id,status,amount')->latest('id')->limit(200)->get()->map(fn (PartnerAddonTask $t) => [
                ...$t->only(['id', 'addon', 'status', 'note']), 'partner' => $t->reseller?->name, 'paid' => $t->charge?->status === 'paid', 'created_at' => $t->created_at?->toIso8601String()]),
            'capacity' => [...Capacity::status(), 'by_status' => WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')],
            'addonLabels' => collect(Partners::ADDONS)->map(fn ($a) => __($a['label'])),
        ]);
    }

    public function assignPlan(Request $request, int $partner): RedirectResponse
    {
        $r = Reseller::with('partnerPlan')->findOrFail($partner);
        $plan = PartnerPlan::findOrFail($request->validate(['plan_id' => ['required', 'integer']])['plan_id']);
        Partners::assignPlan($r, $plan, $request->user());
        $this->toast(__('Plan assigned: :plan.', ['plan' => $plan->name]));

        return back();
    }

    public function waive(Request $request, int $partner): RedirectResponse
    {
        $r = Reseller::findOrFail($partner);
        $on = $request->boolean('waived');
        $r->forceFill(['conditions_waived' => $on, ...($on ? ['warning_since' => null, 'warning_reason' => null, 'partner_status' => $r->partner_status === 'legacy' ? 'legacy' : 'active'] : [])])->save();
        if ($on && $r->domain_sleeping_at) {
            Partners::wake($r);
        }
        Audit::log('admin.partner_conditions_waived', $r, ['waived' => $on]);
        $this->toast($on ? __('Conditions waived.') : __('Conditions apply again.'));

        return back();
    }

    /** Approve a website application: partner account + plan + invite e-mail (set password, agreement link). */
    public function approve(Request $request, int $lead): RedirectResponse
    {
        $l = MarketingLead::where('form', 'partner')->findOrFail($lead);
        abort_if($l->application_status === 'approved', 422, __('Already approved.'));
        $data = $request->validate(['plan_id' => ['required', 'integer'], 'slug' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/']]);
        $plan = PartnerPlan::findOrFail($data['plan_id']);

        $r = DB::transaction(function () use ($l, $plan, $data, $request) {
            $user = User::where('email', $l->email)->first();
            if (! $user) {
                $user = User::create(['name' => $l->name, 'email' => $l->email, 'phone' => $l->phone, 'password' => Str::password(32)]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            abort_if($user->ownedReseller, 422, __('This person already has a partner account.'));
            $name = trim((string) ($l->agency_name ?: $l->business_name));
            $slug = $data['slug'] ?? Str::slug(Str::limit($name, 30, ''));
            $base = $slug ?: 'partner';
            for ($i = 2; Reseller::where('slug', $slug)->exists() || in_array($slug, config('msgsaas.reserved_subdomains', []), true); $i++) {
                $slug = $base.'-'.$i;
            }
            $r = Reseller::create(['owner_user_id' => $user->id, 'name' => $name, 'slug' => $slug, 'status' => 'active', 'max_workspaces' => null, 'commission_rate' => 0]);
            $r->forceFill(['application_lead_id' => $l->id])->save();
            Partners::ensureBranding($r)->update(['support_email' => $l->email]);
            if (! $user->current_workspace_id) {
                $user->switchWorkspace(Workspace::createFor($user, $name.' (partner account)'));
            }
            Partners::assignPlan($r, $plan, $request->user());
            $l->update(['application_status' => 'approved', 'reseller_id' => $r->id]);

            return $r;
        });

        $token = Password::broker()->createToken($r->owner);
        $setPassword = url(route('password.reset', ['token' => $token, 'email' => $r->owner->email], false));
        Partners::mail($r, __('Welcome to the partner programme'), __("Hi :name,\n\nYour partner account (:plan) is ready.\n\n1. Set your password: :link\n2. Read and accept the partner agreement (:version): :agreement\n3. Your partner dashboard: :dashboard\n\nWelcome aboard!", [
            'name' => $r->owner->name, 'plan' => $plan->name, 'link' => $setPassword, 'version' => Settings::get('partners.agreement_version'),
            'agreement' => Settings::get('partners.agreement_url'), 'dashboard' => url('/reseller/programme'),
        ]));
        Audit::log('admin.partner_approved', $r, ['lead' => $l->id, 'plan' => $plan->slug]);
        $this->toast(__('Approved. :name got an invite e-mail.', ['name' => $r->owner->email]));

        return back();
    }

    public function reject(Request $request, int $lead): RedirectResponse
    {
        $l = MarketingLead::where('form', 'partner')->findOrFail($lead);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $l->update(['application_status' => 'rejected', 'application_note' => $data['reason']]);
        Audit::log('admin.partner_rejected', null, ['lead' => $l->id]);
        $this->toast(__('Application rejected.'));

        return back();
    }

    /** Test applications (name starts with "TEST") can be removed. */
    public function destroyApplication(int $lead): RedirectResponse
    {
        $l = MarketingLead::where('form', 'partner')->where('is_test', true)->findOrFail($lead);
        $l->capiEvents()->delete();
        $l->delete();
        $this->toast(__('Test application deleted.'));

        return back();
    }

    public function payoutPaid(Request $request, int $payout): RedirectResponse
    {
        Referrals::markPaid(PartnerPayout::findOrFail($payout), $request->user(), $request->validate(['reference' => ['required', 'string', 'max:100']])['reference']);
        $this->toast(__('Payout marked as paid.'));

        return back();
    }

    public function payoutReject(Request $request, int $payout): RedirectResponse
    {
        Referrals::reject(PartnerPayout::findOrFail($payout), $request->user(), $request->validate(['note' => ['required', 'string', 'max:255']])['note']);
        $this->toast(__('Payout rejected.'));

        return back();
    }

    public function task(Request $request, int $task): RedirectResponse
    {
        $t = PartnerAddonTask::findOrFail($task);
        $t->update($request->validate(['status' => ['required', Rule::in(PartnerAddonTask::STATUSES)], 'note' => ['nullable', 'string', 'max:500']]));
        Audit::log('admin.partner_task_updated', $t, ['status' => $t->status]);

        return back();
    }

    public function capacity(Request $request): RedirectResponse
    {
        Settings::set(['whatsapp.max_live_sessions' => $request->validate(['max' => ['required', 'integer', 'min:1', 'max:10000']])['max']], $request->user());
        $this->toast(__('Capacity limit saved.'));

        return back();
    }

    /** Admin waives (forgives) a pending charge; read-only lifts if nothing else is overdue. */
    public function waiveCharge(int $charge): RedirectResponse
    {
        $c = PartnerCharge::where('status', 'pending')->findOrFail($charge);
        $c->update(['status' => 'waived']);
        if ($c->workspace_id && ($ws = Workspace::withoutGlobalScopes()->find($c->workspace_id))) {
            Partners::refreshReadOnly($ws);
        }
        Audit::log('admin.partner_charge_waived', $c, ['amount' => (string) $c->amount]);
        $this->toast(__('Charge waived.'));

        return back();
    }
}
