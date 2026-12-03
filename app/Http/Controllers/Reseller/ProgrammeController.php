<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PartnerCharge;
use App\Models\PartnerPayout;
use App\Models\PartnerPlan;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Billing\PaymentConfig;
use App\Support\Partners\Partners;
use App\Support\Partners\Referrals;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Reseller panel → Partner programme: plan, customers, charges & payments, conditions, referrals, payouts, add-ons. */
class ProgrammeController extends Controller
{
    public function index(Request $request, Reseller $reseller): Response
    {
        $r = $reseller->load('partnerPlan', 'pendingPartnerPlan');
        $owner = $request->user();
        // Partner charges are paid from the owner's own account (platform checkout): make sure it exists.
        if ($r->isPartner() && ! $owner->current_workspace_id) {
            $ws = Workspace::createFor($owner, $r->name.' (partner account)');
            $owner->switchWorkspace($ws);
        }
        $live = Partners::livePaidCount($r);
        $plan = $r->partnerPlan;
        $rules = $plan?->conditions ?? [];

        $customers = Partners::customers($r)->orderBy('name')->get(['id', 'name', 'partner_tier', 'partner_interval', 'partner_paid_until', 'partner_trial_ends_at', 'partner_auto_renew', 'read_only_at', 'first_paid_at']);

        return Inertia::render('reseller/programme', [
            'partner' => [
                'is_partner' => $r->isPartner(),
                'status' => $r->partner_status,
                'plan' => $plan ? [...$plan->only(['id', 'slug', 'name', 'type', 'term_months', 'included_accounts', 'conditions_summary', 'priority_support', 'android_app_included']),
                    'fee' => (float) $plan->fee, 'prices' => $plan->publicFields()['wholesale']] : null,
                'pending_plan' => $r->pendingPartnerPlan?->only(['slug', 'name']),
                'started_at' => $r->partner_started_at?->toIso8601String(),
                'term_ends_at' => $r->partner_term_ends_at?->toIso8601String(),
                'activated_at' => $r->activated_at?->toIso8601String(),
                'included' => ['total' => $r->included_accounts_total, 'used' => $r->included_accounts_used],
                'wholesale_interval' => $r->wholesale_interval,
                'warning_reason' => $r->warning_reason,
                'domain_sleeping' => $r->domainSleeping(),
                'fallback_url' => Partners::fallbackUrl($r),
                'conditions_waived' => $r->conditions_waived,
                'agreement' => ['version' => $r->agreement_version, 'accepted_at' => $r->agreement_accepted_at?->toIso8601String(), 'url' => Settings::get('partners.agreement_url')],
            ],
            'volume' => ['live_paid' => $live, 'discount_pct' => Partners::discountFor($live), 'next' => Partners::nextTier($live), 'tiers' => Partners::volumeTiers()],
            'conditions' => $rules && ($rules['first_window_days'] ?? null) ? [
                'window_days' => (int) $rules['first_window_days'], 'min_paid' => (int) $rules['first_window_min_paid'],
                'paid_so_far' => Partners::customers($r)->whereNotNull('first_paid_at')->count(),
                'days_left' => $r->activated_at ? max(0, (int) now()->diffInDays($r->activated_at->copy()->addDays((int) $rules['first_window_days']), false)) : null,
            ] : null,
            'customers' => $customers->map(fn (Workspace $w) => [
                ...$w->only(['id', 'name', 'partner_tier', 'partner_interval', 'partner_auto_renew']),
                'paid_until' => $w->partner_paid_until?->toIso8601String(), 'trial_ends_at' => $w->partner_trial_ends_at?->toIso8601String(),
                'read_only' => $w->read_only_at !== null, 'live' => $w->partner_paid_until?->isFuture() ?? false,
            ]),
            'renewals' => $customers->filter(fn ($w) => $w->partner_paid_until && $w->partner_paid_until->between(now(), now()->addDays(30)))
                ->map(fn ($w) => ['id' => $w->id, 'name' => $w->name, 'paid_until' => $w->partner_paid_until->toIso8601String(), 'auto_renew' => $w->partner_auto_renew])->values(),
            'charges' => PartnerCharge::where('reseller_id', $r->id)->latest('id')->limit(100)->get()->map(fn (PartnerCharge $c) => [
                ...$c->only(['id', 'kind', 'description', 'tier', 'addon', 'status', 'discount_pct', 'used_included', 'payment_id']),
                'amount' => (float) $c->amount, 'list_amount' => (float) $c->list_amount,
                'due_at' => $c->due_at?->toIso8601String(), 'paid_at' => $c->paid_at?->toIso8601String(),
                'overdue' => $c->status === 'pending' && $c->due_at?->lte(now()->subDays((int) (Settings::get('partners.unpaid_grace_days') ?? 7))),
            ]),
            'payments' => $owner->current_workspace_id ? Payment::withoutGlobalScopes()->where('workspace_id', $owner->current_workspace_id)->where('purpose', 'partner')->latest('id')->limit(30)
                ->get(['id', 'total', 'method', 'status', 'reference', 'reject_reason', 'created_at']) : [],
            'invoices' => $owner->current_workspace_id ? Invoice::withoutGlobalScopes()->where('workspace_id', $owner->current_workspace_id)->whereIn('payment_id', Payment::withoutGlobalScopes()->where('purpose', 'partner')->select('id'))
                ->latest('id')->limit(30)->get(['id', 'number', 'total', 'created_at']) : [],
            'referral' => [
                'code' => $r->referral_code,
                'link' => $r->referral_code ? 'https://msgcrm.in/?ref='.$r->referral_code : null,
                'signup_link' => $r->referral_code ? url('/register?ref='.$r->referral_code) : null,
                'customers' => User::where('referred_by_reseller_id', $r->id)->latest('referred_at')->limit(100)->get(['id', 'name', 'referred_at'])
                    ->map(fn ($u) => ['name' => $u->name, 'referred_at' => $u->referred_at?->toIso8601String()]),
                'rate' => (int) (Settings::get('partners.referral_rate') ?? 20), 'months' => (int) (Settings::get('partners.referral_months') ?? 12),
                'balance' => Referrals::balance($r), 'available' => Referrals::available($r), 'payout_min' => (float) (Settings::get('partners.payout_min') ?? 1000),
                'ledger' => ResellerLedgerEntry::where('reseller_id', $r->id)->latest('id')->limit(100)->get(['id', 'type', 'amount', 'balance_after', 'description', 'created_at']),
                'payouts' => PartnerPayout::where('reseller_id', $r->id)->latest('id')->limit(30)->get(['id', 'amount', 'method', 'status', 'reference', 'note', 'created_at']),
            ],
            'addons' => collect(Partners::ADDONS)->map(fn ($a, $k) => ['key' => $k, 'label' => __($a['label']), 'price' => (float) Settings::get($a['setting']), 'per_customer' => $a['per_customer'], 'one_time' => $a['one_time'],
                'available' => ! ($a['whitelabel'] ?? false) || $r->isWhiteLabel(), 'included' => $k === 'android_app' && (bool) $plan?->android_app_included])->values(),
            'plans' => PartnerPlan::where('is_active', true)->orderBy('sort')->get()->map(fn ($p) => [...$p->publicFields(), 'id' => $p->id]),
            'upgrade_credit' => Partners::upgradeCredit($r),
            // Partner charges are always paid to the platform: its enabled methods and bank details.
            'methods' => PaymentConfig::platform()->public(),
            'trials' => ['active' => Partners::activeTrials($r), 'max' => (int) (Settings::get('partners.max_trials') ?? 10), 'days' => (int) (Settings::get('partners.trial_days') ?? 14)],
        ]);
    }

    public function changePlan(Request $request, Reseller $reseller): RedirectResponse
    {
        $plan = PartnerPlan::where('is_active', true)->findOrFail($request->validate(['plan_id' => ['required', 'integer']])['plan_id']);
        abort_unless($reseller->isPartner(), 403);
        abort_if($plan->id === $reseller->partner_plan_id, 422, __('That is already your plan.'));
        $charge = Partners::requestPlanChange($reseller->load('partnerPlan'), $plan);
        $this->toast($charge ? __('Pay the upgrade charge to switch to :plan.', ['plan' => $plan->name]) : __(':plan starts when your current term ends.', ['plan' => $plan->name]));

        return back();
    }

    public function interval(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['interval' => ['required', Rule::in(['year', 'month'])]]);
        abort_if($data['interval'] === 'month' && $reseller->partnerPlan?->wholesale_starter_month === null, 422);
        $reseller->forceFill(['wholesale_interval' => $data['interval']])->save();

        return back();
    }

    public function buyAddon(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['addon' => ['required', Rule::in(array_keys(Partners::ADDONS))], 'workspace_id' => ['nullable', 'integer']]);
        abort_unless($reseller->isPartner(), 403);
        $ws = ! empty($data['workspace_id']) ? Partners::customers($reseller)->findOrFail($data['workspace_id']) : null;
        $c = Partners::buyAddon($reseller->load('partnerPlan'), $data['addon'], $ws);
        Audit::log('partner.addon_bought', $c, ['addon' => $data['addon']]);
        $this->toast((float) $c->amount > 0 ? __('Added to your charges. Pay it to start.') : __('Added.'));

        return back();
    }

    public function customerTier(Request $request, Reseller $reseller, int $customer): RedirectResponse
    {
        $data = $request->validate(['tier' => ['required', Rule::in(['starter', 'premium'])]]);
        $ws = Partners::customers($reseller)->findOrFail($customer);
        $c = Partners::changeTier($reseller->load('partnerPlan'), $ws, $data['tier']);
        $this->toast($c ? __('Upgrade charge added: :amount.', ['amount' => '₹'.number_format((float) $c->amount, 2)]) : __('Saved. A downgrade applies from the next renewal.'));

        return back();
    }

    public function customerRenew(Request $request, Reseller $reseller, int $customer): RedirectResponse
    {
        $ws = Partners::customers($reseller)->findOrFail($customer);
        $ws->forceFill(['partner_auto_renew' => $request->boolean('auto_renew')])->save();

        return back();
    }

    /** Convert a trial into a paid customer account. */
    public function customerCharge(Request $request, Reseller $reseller, int $customer): RedirectResponse
    {
        $data = $request->validate(['tier' => ['nullable', Rule::in(['starter', 'premium'])], 'interval' => ['nullable', Rule::in(['year', 'month'])]]);
        $ws = Partners::customers($reseller)->findOrFail($customer);
        abort_if($ws->partner_paid_until?->isFuture() || PartnerCharge::where('workspace_id', $ws->id)->where('status', 'pending')->exists(), 422, __('This customer is already paid or has a charge waiting.'));
        Partners::chargeCustomer($reseller->load('partnerPlan'), $ws, $data['tier'] ?? $ws->partner_tier ?? 'starter', $data['interval'] ?? $reseller->wholesale_interval);
        $this->toast(__('Charge added.'));

        return back();
    }

    public function requestPayout(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['method' => ['required', Rule::in(['upi', 'bank'])], 'details' => ['required', 'string', 'min:5', 'max:300']]);
        Referrals::requestPayout($reseller, $request->user(), $data['method'], $data['details']);
        $this->toast(__('Payout requested. We pay within a few working days.'));

        return back();
    }

    public function agreement(Reseller $reseller): Response
    {
        return Inertia::render('reseller/agreement', [
            'version' => Settings::get('partners.agreement_version'), 'url' => Settings::get('partners.agreement_url'),
            'accepted_at' => $reseller->agreement_version === Settings::get('partners.agreement_version') ? $reseller->agreement_accepted_at?->toIso8601String() : null,
            'whitelabel' => $reseller->isWhiteLabel(),
        ]);
    }

    public function acceptAgreement(Request $request, Reseller $reseller): RedirectResponse
    {
        $request->validate(['accept' => ['accepted']]);
        $reseller->forceFill(['agreement_version' => Settings::get('partners.agreement_version'), 'agreement_accepted_at' => now()])->save();
        Audit::log('partner.agreement_accepted', $reseller, ['version' => $reseller->agreement_version]);

        return redirect()->route('reseller.programme');
    }
}
