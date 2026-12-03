<?php

namespace App\Support\Partners;

use App\Models\PartnerAddonTask;
use App\Models\PartnerCharge;
use App\Models\PartnerPlan;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\ResellerBranding;
use App\Models\User;
use App\Models\Workspace;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Audit;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Partner programme on top of the existing reseller system (docs/PARTNERS.md).
 *
 * - Partner = a reseller with a partner plan (partner_plans). Existing resellers stay "legacy" until an admin assigns a plan.
 * - Wholesale: creating / renewing / changing a customer account charges the partner (partner_charges, before GST).
 *   Included accounts are used first; Premium on an included account costs only the Premium − Starter difference.
 *   Yearly charges are prorated to the partner's billing date (anniversary of partner_started_at). The Reseller plan
 *   may bill monthly. Volume discount from the live paid customer count at charge time.
 * - Partners pay through the normal checkout (payments.purpose = "partner", platform payment methods, GST invoice).
 * - A wholesale charge unpaid 7 days after it fell due makes that customer's panel read-only until paid. Never deletes data.
 */
class Partners
{
    public const ADDONS = [
        'extra_number' => ['label' => 'Extra WhatsApp number (per customer, per year)', 'setting' => 'partners.addon_extra_number', 'per_customer' => true, 'one_time' => false],
        'extra_agent' => ['label' => 'Extra agent (per customer, per year)', 'setting' => 'partners.addon_extra_agent', 'per_customer' => true, 'one_time' => false],
        'android_app' => ['label' => 'Branded Android app (setup, first year included)', 'setting' => 'partners.addon_android_setup', 'per_customer' => false, 'one_time' => true, 'whitelabel' => true],
        'landing_page' => ['label' => 'Branded landing page', 'setting' => 'partners.addon_landing_page', 'per_customer' => false, 'one_time' => true],
        'user_guide' => ['label' => 'Branded user guide', 'setting' => 'partners.addon_user_guide', 'per_customer' => false, 'one_time' => true],
        'landing_guide' => ['label' => 'Landing page + user guide', 'setting' => 'partners.addon_landing_guide', 'per_customer' => false, 'one_time' => true],
    ];

    // ---------------------------------------------------------------- customers & volume

    /** The partner's customer workspaces. */
    public static function customers(Reseller $r): Builder
    {
        // The partner's own account (used to pay us) is not a customer.
        return Workspace::withoutGlobalScopes()->where('reseller_id', $r->id)->where('owner_id', '!=', $r->owner_user_id);
    }

    /** Live paid customers: wholesale paid up to a date in the future. */
    public static function livePaidCount(Reseller $r): int
    {
        return self::customers($r)->where('partner_paid_until', '>', now())->count();
    }

    /** @return list<array{min: int, pct: int}> ascending */
    public static function volumeTiers(): array
    {
        $tiers = [];
        foreach (preg_split('/[,\n]+/', (string) Settings::get('partners.volume_tiers')) ?: [] as $part) {
            if (preg_match('/^\s*(\d+)\s*:\s*(\d+)\s*$/', $part, $m)) {
                $tiers[] = ['min' => (int) $m[1], 'pct' => min(90, (int) $m[2])];
            }
        }
        usort($tiers, fn ($a, $b) => $a['min'] <=> $b['min']);

        return $tiers;
    }

    public static function discountFor(int $livePaid): int
    {
        $pct = 0;
        foreach (self::volumeTiers() as $t) {
            if ($livePaid >= $t['min']) {
                $pct = $t['pct'];
            }
        }

        return $pct;
    }

    /** @return array{min: int, pct: int, missing: int}|null the next volume tier */
    public static function nextTier(int $livePaid): ?array
    {
        foreach (self::volumeTiers() as $t) {
            if ($livePaid < $t['min']) {
                return [...$t, 'missing' => $t['min'] - $livePaid];
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- prices

    /** Next yearly billing date: the anniversary of partner_started_at (at least 1 day away). */
    public static function anchor(Reseller $r, ?CarbonInterface $at = null): CarbonInterface
    {
        $at ??= now();
        $start = ($r->partner_started_at ?? $at)->copy();
        $next = $start->copy();
        while ($next->lte($at->copy()->addDay())) {
            $next = $next->addYear();
        }

        return $next;
    }

    public static function price(PartnerPlan $plan, string $tier, string $interval = 'year'): float
    {
        $col = 'wholesale_'.($tier === 'premium' ? 'premium' : 'starter').'_'.($interval === 'month' ? 'month' : 'year');
        $v = $plan->{$col};
        if ($v === null) {
            throw new RuntimeException(__('This plan has no :interval wholesale price.', ['interval' => $interval === 'month' ? __('monthly') : __('yearly')]));
        }

        return (float) $v;
    }

    /** Prorate a yearly price to a period. */
    public static function prorate(float $yearly, CarbonInterface $from, CarbonInterface $to): float
    {
        $days = max(1, (int) ceil($from->diffInSeconds($to) / 86400));

        return round($yearly * min($days, 366) / 365, 2);
    }

    /**
     * What a new customer account (or a renewal) costs the partner right now.
     *
     * @return array{tier: string, interval: string, period_start: CarbonInterface, period_end: CarbonInterface, list_amount: float, discount_pct: int, amount: float, used_included: bool, description: string}
     */
    public static function quoteCustomer(Reseller $r, string $tier, string $interval = 'year', bool $allowIncluded = true, ?CarbonInterface $from = null): array
    {
        $plan = $r->partnerPlan ?? throw new RuntimeException(__('No partner plan.'));
        abort_if($plan->type === 'referral', 422, __('Referral partners do not create customer accounts.'));
        $tier = $tier === 'premium' ? 'premium' : 'starter';
        $interval = $interval === 'month' && $plan->wholesale_starter_month !== null ? 'month' : 'year';
        $from ??= now();
        $includedLeft = $allowIncluded && $interval === 'year' && $r->included_accounts_used < $r->included_accounts_total
            && (! $r->partner_term_ends_at || $r->partner_term_ends_at->isFuture());

        if ($includedLeft) {
            $end = $r->partner_term_ends_at ?? self::anchor($r, $from);
            $list = $tier === 'premium' ? self::prorate(self::price($plan, 'premium') - self::price($plan, 'starter'), $from, $end) : 0.0;
            $desc = $tier === 'premium' ? __('Included account upgraded to Premium (difference)') : __('Included Starter account');
        } elseif ($interval === 'month') {
            $end = $from->copy()->addMonth();
            $list = self::price($plan, $tier, 'month');
            $desc = __(':tier customer account, 1 month', ['tier' => ucfirst($tier)]);
        } else {
            $end = self::anchor($r, $from);
            $list = self::prorate(self::price($plan, $tier), $from, $end);
            $desc = __(':tier customer account until :date', ['tier' => ucfirst($tier), 'date' => $end->toFormattedDateString()]);
        }
        $pct = $list > 0 ? self::discountFor(self::livePaidCount($r)) : 0;

        return [
            'tier' => $tier, 'interval' => $interval, 'period_start' => $from, 'period_end' => $end, 'list_amount' => $list,
            'discount_pct' => $pct, 'amount' => round($list * (100 - $pct) / 100, 2), 'used_included' => (bool) $includedLeft, 'description' => $desc,
        ];
    }

    /** Charge the partner for a customer account (new or renewal). Free charges (included Starter) are paid at once. */
    public static function chargeCustomer(Reseller $r, Workspace $ws, string $tier, string $interval = 'year', string $kind = 'wholesale', ?CarbonInterface $from = null): PartnerCharge
    {
        return DB::transaction(function () use ($r, $ws, $tier, $interval, $kind, $from) {
            $r = Reseller::whereKey($r->id)->lockForUpdate()->with('partnerPlan')->first();
            $q = self::quoteCustomer($r, $tier, $interval, $kind === 'wholesale', $from);
            $charge = PartnerCharge::create([
                'reseller_id' => $r->id, 'workspace_id' => $ws->id, 'kind' => $kind, 'description' => $q['description'].' · '.$ws->name, 'tier' => $q['tier'],
                'period_start' => $q['period_start'], 'period_end' => $q['period_end'], 'list_amount' => $q['list_amount'], 'discount_pct' => $q['discount_pct'],
                'amount' => $q['amount'], 'used_included' => $q['used_included'], 'status' => 'pending', 'due_at' => $from && $from->isFuture() ? $from : now(),
            ]);
            if ($q['used_included']) {
                $r->increment('included_accounts_used');
            }
            $ws->forceFill(['partner_tier' => $q['tier'], 'partner_interval' => $q['interval']])->save();
            if ((float) $charge->amount <= 0) {
                self::markPaid($charge);
            }

            return $charge->fresh();
        });
    }

    /** Customer moves Starter → Premium: the prorated difference until the paid-up date. */
    public static function changeTier(Reseller $r, Workspace $ws, string $tier): ?PartnerCharge
    {
        $tier = $tier === 'premium' ? 'premium' : 'starter';
        if ($ws->partner_tier === $tier) {
            return null;
        }
        if ($tier === 'starter') { // downgrade: takes effect at renewal, no refund
            $ws->forceFill(['partner_tier' => 'starter'])->save();

            return null;
        }
        $plan = $r->partnerPlan;
        $until = $ws->partner_paid_until && $ws->partner_paid_until->isFuture() ? $ws->partner_paid_until : self::anchor($r);
        $interval = $ws->partner_interval === 'month' ? 'month' : 'year';
        $list = $interval === 'month'
            ? round((self::price($plan, 'premium', 'month') - self::price($plan, 'starter', 'month')) * max(1, now()->diffInDays($until)) / 30, 2)
            : self::prorate(self::price($plan, 'premium') - self::price($plan, 'starter'), now(), $until);
        $pct = self::discountFor(self::livePaidCount($r));
        $charge = PartnerCharge::create(['reseller_id' => $r->id, 'workspace_id' => $ws->id, 'kind' => 'tier_upgrade', 'tier' => 'premium',
            'description' => __('Upgrade to Premium until :date · :name', ['date' => $until->toFormattedDateString(), 'name' => $ws->name]),
            'period_start' => now(), 'period_end' => $until, 'list_amount' => $list, 'discount_pct' => $pct, 'amount' => round($list * (100 - $pct) / 100, 2), 'status' => 'pending', 'due_at' => now()]);
        $ws->forceFill(['partner_tier' => 'premium'])->save();

        return $charge;
    }

    // ---------------------------------------------------------------- payment

    /** Charges paid by an approved checkout payment (Billing::apply, purpose "partner"). */
    public static function applyPayment(Payment $p): void
    {
        $charges = PartnerCharge::whereIn('id', (array) ($p->addons['charge_ids'] ?? []))->where('status', 'pending')->get();
        foreach ($charges as $c) {
            self::markPaid($c, $p);
        }
        if ($charges->isNotEmpty() && ($r = Reseller::find($charges->first()->reseller_id))) {
            $what = $charges->map(fn (PartnerCharge $c) => $c->description)->filter()->unique()->implode('; ');
            AdminAlerts::fire('partner_charge_paid', ['partner' => $r->name, 'amount' => '₹'.number_format((float) $p->total, 2), 'what' => Str::limit($what, 140)],
                [['Partner', $r->name], ['Amount (incl. GST)', '₹'.number_format((float) $p->total, 2)], ['Charges', $charges->map(fn ($c) => $c->description.' – ₹'.number_format((float) $c->amount, 2))->implode("\n")], ['Method', strtoupper((string) $p->method)], ['Payment', '#'.$p->id]],
                '/admin/partners');
        }
    }

    public static function markPaid(PartnerCharge $c, ?Payment $p = null): void
    {
        $c->forceFill(['status' => 'paid', 'paid_at' => now(), 'payment_id' => $p?->id ?? $c->payment_id])->save();
        $r = Reseller::with('partnerPlan')->find($c->reseller_id);

        if ($c->workspace_id && in_array($c->kind, ['wholesale', 'renewal', 'tier_upgrade'], true)) {
            $ws = Workspace::withoutGlobalScopes()->find($c->workspace_id);
            if ($ws) {
                $until = $c->period_end && (! $ws->partner_paid_until || $c->period_end->gt($ws->partner_paid_until)) ? $c->period_end : $ws->partner_paid_until;
                $tierPlan = self::tierPlan($c->tier ?? $ws->partner_tier ?? 'starter');
                $ws->forceFill([
                    'partner_paid_until' => $until, 'partner_trial_ends_at' => null, 'first_paid_at' => $ws->first_paid_at ?? now(),
                    // No plan yet (or still on a tier plan): the customer gets the tier's platform plan until the paid-up date.
                    ...(($ws->plan_id === null || in_array($ws->plan_id, [self::tierPlan('starter')?->id, self::tierPlan('premium')?->id], true)) && $tierPlan
                        ? ['plan_id' => $tierPlan->id, 'plan_expires_at' => $until] : []),
                ])->save();
                self::refreshReadOnly($ws);
            }
            if ($r && $r->isPartner()) {
                $r->forceFill(['activated_at' => $r->activated_at ?? now(), 'no_live_paid_since' => null])->save();
                if ($r->domain_sleeping_at) {
                    self::wake($r);
                }
            }
        }
        if ($c->workspace_id && $c->kind === 'addon' && in_array($c->addon, ['extra_number', 'extra_agent'], true)) {
            $ws = Workspace::withoutGlobalScopes()->find($c->workspace_id);
            if ($ws) {
                $a = $ws->addons ?? [];
                $key = $c->addon === 'extra_number' ? 'extra_numbers' : 'extra_agents';
                $a[$key] = (int) ($a[$key] ?? 0) + 1;
                $a['expires_at'] = ($c->period_end ?? $ws->partner_paid_until ?? now()->addYear())->toIso8601String();
                $ws->forceFill(['addons' => $a])->save();
            }
        }
        if ($c->kind === 'addon' && (self::ADDONS[$c->addon]['one_time'] ?? false)) {
            PartnerAddonTask::firstOrCreate(['partner_charge_id' => $c->id], ['reseller_id' => $c->reseller_id, 'addon' => $c->addon, 'status' => 'new']);
        }
        if ($r && in_array($c->kind, ['partner_fee', 'upgrade'], true)) {
            self::startPlan($r, PartnerPlan::find($c->meta['plan_id'] ?? $r->partner_plan_id) ?? $r->partnerPlan);
        }
    }

    /** Platform plan behind a tier (Settings, else the first active platform plan whose name starts with the tier). */
    public static function tierPlan(string $tier): ?Plan
    {
        $id = Settings::get($tier === 'premium' ? 'partners.premium_plan_id' : 'partners.starter_plan_id');

        return ($id ? Plan::whereNull('reseller_id')->find($id) : null)
            ?? Plan::whereNull('reseller_id')->where('is_active', true)->where('name', 'like', ($tier === 'premium' ? 'Premium' : 'Starter').'%')->orderBy('id')->first();
    }

    /** Read-only while a wholesale charge for this customer is unpaid 7 days after it fell due; lifted when paid. */
    public static function refreshReadOnly(Workspace $ws): void
    {
        $grace = max(0, (int) (Settings::get('partners.unpaid_grace_days') ?? 7));
        $overdue = PartnerCharge::where('workspace_id', $ws->id)->where('status', 'pending')->whereIn('kind', ['wholesale', 'renewal', 'tier_upgrade'])
            ->where('due_at', '<=', now()->subDays($grace))->exists();
        if ($overdue && ! $ws->read_only_at) {
            $ws->forceFill(['read_only_at' => now(), 'read_only_reason' => 'partner_unpaid'])->save();
            Audit::log('partner.customer_read_only', $ws, ['reseller_id' => $ws->reseller_id], workspaceId: $ws->id);
        } elseif (! $overdue && $ws->read_only_reason === 'partner_unpaid') {
            $ws->forceFill(['read_only_at' => null, 'read_only_reason' => null])->save();
            Audit::log('partner.customer_restored', $ws, ['reseller_id' => $ws->reseller_id], workspaceId: $ws->id);
        }
    }

    // ---------------------------------------------------------------- plans, upgrades, terms

    /** Admin assigns (or changes) a partner plan. Paid plans wait for their fee; free plans start at once. */
    public static function assignPlan(Reseller $r, PartnerPlan $plan, ?User $by = null): ?PartnerCharge
    {
        $r->forceFill(['referral_code' => $r->referral_code ?? self::newReferralCode(), 'partner_plan_id' => $r->partner_plan_id ?? $plan->id])->save();
        $charge = null;
        if ((float) $plan->fee > 0) {
            $credit = self::upgradeCredit($r);
            $charge = PartnerCharge::create(['reseller_id' => $r->id, 'kind' => $r->partner_started_at ? 'upgrade' : 'partner_fee', 'status' => 'pending', 'due_at' => now(),
                'description' => __(':plan partner fee', ['plan' => $plan->name]).($credit > 0 ? ' '.__('(less :amount credit for unused time)', ['amount' => number_format($credit, 2)]) : ''),
                'list_amount' => (float) $plan->fee, 'amount' => max(0, round((float) $plan->fee - $credit, 2)), 'meta' => ['plan_id' => $plan->id, 'credit' => $credit]]);
            if ($r->partner_status === 'legacy' || ! $r->partner_started_at) {
                $r->forceFill(['partner_plan_id' => $plan->id, 'partner_status' => 'applied'])->save();
            }
            if ((float) $charge->amount <= 0) {
                self::markPaid($charge);
            }
        } else {
            self::startPlan($r, $plan);
        }
        Audit::log('partner.plan_assigned', $r, ['plan' => $plan->slug, 'by' => $by?->id]);

        return $charge;
    }

    public static function startPlan(Reseller $r, PartnerPlan $plan): void
    {
        $r->forceFill([
            'partner_plan_id' => $plan->id, 'pending_partner_plan_id' => null, 'partner_status' => 'active',
            'partner_started_at' => now(), 'partner_term_ends_at' => $plan->term_months ? now()->addMonths($plan->term_months) : null,
            'included_accounts_total' => $plan->included_accounts, 'included_accounts_used' => 0,
            'wholesale_interval' => $plan->wholesale_starter_month !== null ? ($r->wholesale_interval ?? 'year') : 'year',
            'referral_code' => $r->referral_code ?? self::newReferralCode(),
            'warning_since' => null, 'warning_reason' => null,
        ])->save();
        $r->load('partnerPlan');
    }

    /** Unused, prorated part of the current fee (credited on an upgrade). */
    public static function upgradeCredit(Reseller $r): float
    {
        $plan = $r->partnerPlan;
        if (! $plan || (float) $plan->fee <= 0 || ! $r->partner_started_at || ! $r->partner_term_ends_at || $r->partner_term_ends_at->isPast()) {
            return 0.0;
        }
        $total = max(1, $r->partner_started_at->diffInSeconds($r->partner_term_ends_at));
        $left = max(0, now()->diffInSeconds($r->partner_term_ends_at, false));

        return round((float) $plan->fee * $left / $total, 2);
    }

    /** Partner asks for another plan: higher fee = upgrade now (with credit); lower = downgrade at term end. */
    public static function requestPlanChange(Reseller $r, PartnerPlan $to): ?PartnerCharge
    {
        $from = $r->partnerPlan;
        if ($from && (float) $to->fee < (float) $from->fee && $r->partner_term_ends_at?->isFuture()) {
            $r->forceFill(['pending_partner_plan_id' => $to->id])->save();
            Audit::log('partner.downgrade_scheduled', $r, ['to' => $to->slug]);

            return null;
        }

        return self::assignPlan($r, $to);
    }

    public static function newReferralCode(): string
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (Reseller::where('referral_code', $code)->exists() || preg_match('/[O0I1]/', $code));

        return $code;
    }

    // ---------------------------------------------------------------- domain sleep

    public static function sleep(Reseller $r): void
    {
        $r->forceFill(['domain_sleeping_at' => now(), 'partner_status' => 'domain_sleeping'])->save();
        Audit::log('partner.domain_sleeping', $r, []);
        AdminAlerts::fire('partner_warning', ['partner' => $r->name, 'state' => 'Custom domain sleeping', 'reason' => 'No live paid customer for 60 days.'], [['Partner', $r->name], ['State', 'Custom domain sleeping'], ['Fallback login', self::fallbackUrl($r)]], '/admin/partners');
        self::mail($r, __('Your custom domain is sleeping'), __("You have had no live paid customer for 60 days, so your custom domain now shows a \"temporarily unavailable\" page. Your customers keep working and can log in at :url.\n\nIt wakes up by itself as soon as you have a paid customer again.", ['url' => self::fallbackUrl($r)]));
    }

    public static function wake(Reseller $r): void
    {
        $r->forceFill(['domain_sleeping_at' => null, 'partner_status' => $r->warning_since ? 'warning' : 'active'])->save();
        Audit::log('partner.domain_woke', $r, []);
    }

    /** Where customers log in while the custom domain sleeps: the platform host with the partner's brand. */
    public static function fallbackUrl(Reseller $r): string
    {
        $host = config('msgsaas.platform_host') ?: parse_url((string) config('app.url'), PHP_URL_HOST);

        return 'https://'.$host.'/p/'.$r->slug;
    }

    // ---------------------------------------------------------------- daily job

    /**
     * Conditions (free white-label: 3 paid in 90 days, then ≥ 1 live paid; 2-year: sleep rule), domain sleep / wake,
     * renewal charges 7 days ahead, read-only for overdue charges, scheduled downgrades and term renewals.
     *
     * @return array<string, int> counts for the log
     */
    public static function runDaily(): array
    {
        $n = ['warned' => 0, 'slept' => 0, 'woke' => 0, 'renewals' => 0, 'read_only' => 0, 'terms' => 0, 'android_renewals' => 0];

        foreach (Reseller::with('partnerPlan', 'pendingPartnerPlan')->whereNotNull('partner_plan_id')->where('partner_status', '!=', 'legacy')->where('status', 'active')->get() as $r) {
            // Term end: scheduled downgrade, or the next term (fee charge for paid plans, included accounts reset).
            if ($r->partner_term_ends_at && $r->partner_term_ends_at->isPast()) {
                $n['terms']++;
                $next = $r->pendingPartnerPlan ?? $r->partnerPlan;
                if ((float) $next->fee > 0) {
                    if (! PartnerCharge::where('reseller_id', $r->id)->where('status', 'pending')->whereIn('kind', ['partner_fee', 'upgrade'])->exists()) {
                        PartnerCharge::create(['reseller_id' => $r->id, 'kind' => 'partner_fee', 'status' => 'pending', 'due_at' => now(), 'description' => __(':plan partner fee (renewal)', ['plan' => $next->name]),
                            'list_amount' => (float) $next->fee, 'amount' => (float) $next->fee, 'meta' => ['plan_id' => $next->id]]);
                    }
                } else {
                    self::startPlan($r, $next);
                }
            }

            $live = self::livePaidCount($r);
            $rules = $r->partnerPlan?->conditions ?? [];

            if ($live > 0 && $r->no_live_paid_since) {
                $r->forceFill(['no_live_paid_since' => null])->save();
            } elseif ($live === 0 && ! $r->no_live_paid_since && $r->activated_at) {
                $r->forceFill(['no_live_paid_since' => now()])->save();
            }

            if ($rules && ! $r->conditions_waived) {
                $reason = null;
                $window = (int) ($rules['first_window_days'] ?? 0);
                if ($window && $r->activated_at) {
                    $windowEnd = $r->activated_at->copy()->addDays($window);
                    // Checked once the first window is over: enough paid customers inside it, then always ≥ 1 live paid.
                    if ($windowEnd->isPast()) {
                        $inWindow = self::customers($r)->whereNotNull('first_paid_at')->where('first_paid_at', '<=', $windowEnd)->count();
                        // A missed first window clears once the partner reaches that many live paid customers.
                        if ($inWindow < (int) ($rules['first_window_min_paid'] ?? 0) && $live < (int) ($rules['first_window_min_paid'] ?? 0)) {
                            $reason = __('Fewer than :n paid customers in your first :d days', ['n' => $rules['first_window_min_paid'], 'd' => $window]);
                        } elseif ($live < (int) ($rules['min_live_paid'] ?? 1)) {
                            $reason = __('No live paid customer');
                        }
                    }
                } elseif (! $window && $r->activated_at && $live < (int) ($rules['min_live_paid'] ?? 0)) {
                    $reason = __('No live paid customer');
                }

                if ($reason && ! $r->warning_since) {
                    $r->forceFill(['warning_since' => now(), 'warning_reason' => mb_substr($reason, 0, 120), 'partner_status' => $r->domain_sleeping_at ? 'domain_sleeping' : 'warning'])->save();
                    AdminAlerts::fire('partner_warning', ['partner' => $r->name, 'state' => 'Partner condition missed', 'reason' => $reason], [['Partner', $r->name], ['Plan', $r->partnerPlan?->name], ['Reason', $reason]], '/admin/partners');
                    self::mail($r, __('Your partner plan needs attention'), __("Partner condition missed: :reason.\n\nYour customers keep working. Add a paid customer to clear this warning.", ['reason' => $reason]));
                    $n['warned']++;
                } elseif (! $reason && $r->warning_since) {
                    $r->forceFill(['warning_since' => null, 'warning_reason' => null, 'partner_status' => $r->domain_sleeping_at ? 'domain_sleeping' : 'active'])->save();
                }

                $sleepDays = (int) ($rules['sleep_after_days'] ?? 0);
                if ($sleepDays && ! $r->domain_sleeping_at && $r->no_live_paid_since && $r->no_live_paid_since->lte(now()->subDays($sleepDays))) {
                    self::sleep($r);
                    $n['slept']++;
                }
            }
            if ($r->domain_sleeping_at && ($live > 0 || $r->conditions_waived)) {
                self::wake($r);
                $n['woke']++;
            }

            // Renewal charges 7 days before a customer's paid-up date (auto-renew on).
            foreach (self::customers($r)->where('partner_auto_renew', true)->whereNotNull('partner_paid_until')
                ->whereBetween('partner_paid_until', [now(), now()->addDays(7)])->get() as $ws) {
                $exists = PartnerCharge::where('workspace_id', $ws->id)->where('kind', 'renewal')->where('period_start', '>=', $ws->partner_paid_until->copy()->subMinute())->exists();
                if (! $exists && $r->partnerPlan?->type !== 'referral') {
                    $from = $ws->partner_paid_until->copy();
                    $interval = $ws->partner_interval === 'month' ? 'month' : 'year';
                    $q = self::quoteCustomer($r, $ws->partner_tier ?? 'starter', $interval, false, $from);
                    // Renewals run a full period (yearly: to the billing date after the paid-up date).
                    PartnerCharge::create(['reseller_id' => $r->id, 'workspace_id' => $ws->id, 'kind' => 'renewal', 'tier' => $q['tier'], 'description' => __('Renewal').': '.$q['description'].' · '.$ws->name,
                        'period_start' => $from, 'period_end' => $q['period_end'], 'list_amount' => $q['list_amount'], 'discount_pct' => $q['discount_pct'], 'amount' => $q['amount'], 'status' => 'pending', 'due_at' => $from]);
                    $n['renewals']++;
                }
            }

            // Branded Android app: yearly renewal charge 7 days before each anniversary of the paid purchase.
            if (self::androidRenewal($r)) {
                $n['android_renewals']++;
            }

            // Overdue wholesale charges → read-only (partner e-mailed, one message listing them); paid → restored.
            $turned = [];
            foreach (self::customers($r)->get() as $ws) {
                $before = $ws->read_only_at;
                self::refreshReadOnly($ws);
                if (! $before && $ws->read_only_at) {
                    $n['read_only']++;
                    $turned[] = $ws->name;
                }
            }
            if ($turned) {
                self::mail($r, trans_choice('{1} A customer account is now read-only|[2,*] :n customer accounts are now read-only', count($turned), ['n' => count($turned)]),
                    __("These customer accounts have an unpaid charge more than :d days past its due date, so they are now read-only:\n\n:list\n\nThey can still log in and see their data, but cannot send messages or make changes. Pay the charge in your partner dashboard (Billing) and they are restored straight away.",
                        ['d' => max(0, (int) (Settings::get('partners.unpaid_grace_days') ?? 7)), 'list' => implode("\n", array_map(fn ($x) => '- '.$x, $turned))]));
            }
        }

        return $n;
    }

    // ---------------------------------------------------------------- add-ons

    /** Buy an add-on (charge, pending until paid). Per-customer add-ons are prorated to the customer's paid-up date. */
    public static function buyAddon(Reseller $r, string $addon, ?Workspace $ws = null): PartnerCharge
    {
        $def = self::ADDONS[$addon] ?? abort(422, __('Unknown add-on.'));
        abort_if(($def['whitelabel'] ?? false) && ! $r->isWhiteLabel(), 422, __('Only for white-label partners.'));
        abort_if($def['per_customer'] && (! $ws || $ws->reseller_id !== $r->id), 422, __('Choose one of your customers.'));
        $price = (float) Settings::get($def['setting']);
        $end = null;
        if ($def['per_customer']) {
            $end = $ws->partner_paid_until && $ws->partner_paid_until->isFuture() ? $ws->partner_paid_until : self::anchor($r);
            $price = self::prorate($price, now(), $end);
        }
        if ($addon === 'android_app' && $r->partnerPlan?->android_app_included) {
            $price = 0.0;
        }
        $charge = PartnerCharge::create(['reseller_id' => $r->id, 'workspace_id' => $ws?->id, 'kind' => 'addon', 'addon' => $addon, 'status' => 'pending', 'due_at' => now(),
            'description' => __($def['label']).($ws ? ' · '.$ws->name : ''), 'period_start' => $end ? now() : null, 'period_end' => $end,
            'list_amount' => $price, 'amount' => $price, 'meta' => $addon === 'android_app' ? ['renews_yearly' => (float) Settings::get('partners.addon_android_year')] : null]);
        if ($price <= 0) {
            self::markPaid($charge);
        }

        return $charge->fresh();
    }

    /**
     * Yearly renewal of the branded Android app (Settings partners.addon_android_year, ₹3,999): created 7 days before the
     * anniversary of the paid purchase (then of each paid renewal's period end). Skipped for plans that include the app.
     */
    public static function androidRenewal(Reseller $r): ?PartnerCharge
    {
        if ($r->partnerPlan?->android_app_included) {
            return null;
        }
        $last = PartnerCharge::where('reseller_id', $r->id)->where('kind', 'addon')->where('addon', 'android_app')->where('status', 'paid')
            ->orderByDesc('id')->first();
        if (! $last) {
            return null;
        }
        $from = ($last->period_end ?? ($last->paid_at ?? $last->created_at)->copy()->addYear());
        if ($from->gt(now()->addDays(7))) {
            return null;
        }
        $exists = PartnerCharge::where('reseller_id', $r->id)->where('kind', 'addon')->where('addon', 'android_app')
            ->where('period_start', '>=', $from->copy()->subMinute())->exists();
        if ($exists) {
            return null;
        }
        $price = (float) (Settings::get('partners.addon_android_year') ?? 3999);

        return PartnerCharge::create(['reseller_id' => $r->id, 'kind' => 'addon', 'addon' => 'android_app', 'status' => 'pending', 'due_at' => $from,
            'description' => __('Branded Android app: yearly renewal'), 'period_start' => $from, 'period_end' => $from->copy()->addYear(),
            'list_amount' => $price, 'amount' => $price, 'meta' => ['renewal_of' => $last->id]]);
    }

    // ---------------------------------------------------------------- trials

    public static function activeTrials(Reseller $r): int
    {
        return self::customers($r)->whereNull('partner_paid_until')->where('partner_trial_ends_at', '>', now())->count();
    }

    /** Free trial for a customer account: up to 10 at the same time, normal trial length. */
    public static function startTrial(Reseller $r, Workspace $ws, string $tier = 'starter'): void
    {
        abort_if(self::activeTrials($r) >= (int) (Settings::get('partners.max_trials') ?? 10), 422, __('You already have :n customer trials running. Convert or end one first.', ['n' => Settings::get('partners.max_trials') ?? 10]));
        $days = max(1, (int) (Settings::get('partners.trial_days') ?? 14));
        $plan = self::tierPlan($tier);
        $ws->forceFill(['partner_tier' => $tier === 'premium' ? 'premium' : 'starter', 'partner_trial_ends_at' => now()->addDays($days),
            ...($plan ? ['plan_id' => $plan->id, 'plan_expires_at' => now()->addDays($days)] : [])])->save();
    }

    // ---------------------------------------------------------------- helpers

    /** Plain e-mail to the partner owner (their brand is ours here: it's our programme). */
    public static function mail(Reseller $r, string $subject, string $text): void
    {
        $to = $r->owner?->email;
        if (! $to) {
            return;
        }
        rescue(function () use ($to, $subject, $text) {
            RuntimeConfig::applyMail();
            Mail::raw($text, fn ($m) => $m->to($to)->subject($subject));
        });
    }

    /** Branding row exists for every partner (white-label settings live there). */
    public static function ensureBranding(Reseller $r): ResellerBranding
    {
        return $r->branding()->firstOrCreate([], ['app_name' => $r->name]);
    }
}
