<?php

namespace App\Support\Billing;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Support\Carbon;

/**
 * Plan changes mid-cycle.
 *  - Upgrade (same billing period): credit = current price × days left / days in cycle; the new plan costs the
 *    same formula; pay the difference (+ GST). The expiry date stays; the next renewal is the new plan's full price.
 *  - Monthly → yearly: the yearly plan starts today, the unused monthly value is a credit.
 *  - Downgrade (cheaper plan, or yearly → monthly): applies at the next renewal, no refund.
 */
class Proration
{
    /** @return array{plan: Plan, interval: string, price: float, days_left: int, days_in_cycle: int, credit: float}|null the paid cycle running now */
    public static function current(Workspace $ws): ?array
    {
        if (! $ws->plan_id || ! $ws->plan_expires_at?->isFuture() || ! ($plan = Plan::find($ws->plan_id))) {
            return null;
        }
        $last = Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('purpose', 'plan')->where('status', 'approved')
            ->where('plan_id', $ws->plan_id)->latest('id')->first();
        if (! $last) {
            return null; // trial or a plan given by the team: nothing paid to credit
        }
        $interval = $last->interval === 'year' ? 'year' : 'month';
        $price = (float) ($interval === 'year' ? $plan->price_yearly : $plan->price);
        if ($price <= 0) {
            return null;
        }
        $end = $ws->plan_expires_at->copy()->setTimezone(Expiry::TZ)->startOfDay();
        $cycle = max(1, (int) ($interval === 'year' ? $end->copy()->subYear() : $end->copy()->subMonth())->diffInDays($end));
        $left = min($cycle, max(0, (int) Expiry::daysLeft($ws->plan_expires_at)));

        return ['plan' => $plan, 'interval' => $interval, 'price' => $price, 'days_left' => $left, 'days_in_cycle' => $cycle, 'credit' => round($price * $left / $cycle, 2)];
    }

    /**
     * What buying $new / $interval means now. Null = an ordinary purchase (no paid cycle running, or a renewal of the same plan).
     *
     * @return array{mode: string, from_plan: string, from_interval: string, to_plan: string, to_interval: string, days_left: int, days_in_cycle: int, credit: float, cost: float, pay: float, expires_at: string, next_renewal: array{date: string, amount: float}, lines: list<array{label: string, amount: float}>}|null
     */
    public static function change(Workspace $ws, Plan $new, string $interval): ?array
    {
        $cur = self::current($ws);
        if (! $cur || ($cur['plan']->id === $new->id && $cur['interval'] === $interval)) {
            return null;
        }
        $newPrice = (float) ($interval === 'year' ? $new->price_yearly : $new->price);
        $base = ['from_plan' => $cur['plan']->name, 'from_interval' => $cur['interval'], 'to_plan' => $new->name, 'to_interval' => $interval,
            'days_left' => $cur['days_left'], 'days_in_cycle' => $cur['days_in_cycle'], 'credit' => $cur['credit']];
        $creditLine = ['label' => __('Credit: unused :plan (:n of :d days)', ['plan' => $cur['plan']->name, 'n' => $cur['days_left'], 'd' => $cur['days_in_cycle']]), 'amount' => -$cur['credit']];

        if ($cur['interval'] === 'month' && $interval === 'year') {
            $expires = now()->addYear()->endOfDay();

            return [...$base, 'mode' => 'to_yearly', 'cost' => $newPrice, 'pay' => max(0, round($newPrice - $cur['credit'], 2)), 'expires_at' => $expires->toIso8601String(),
                'next_renewal' => ['date' => $expires->toIso8601String(), 'amount' => $newPrice],
                'lines' => [['label' => $new->name.' — '.__('12 months, from today'), 'amount' => $newPrice], $creditLine]];
        }
        if ($interval !== $cur['interval'] || $newPrice <= $cur['price']) {
            return [...$base, 'mode' => 'downgrade', 'cost' => 0.0, 'pay' => 0.0, 'expires_at' => $ws->plan_expires_at->toIso8601String(),
                'next_renewal' => ['date' => $ws->plan_expires_at->toIso8601String(), 'amount' => $newPrice], 'lines' => []];
        }
        $cost = round($newPrice * $cur['days_left'] / $cur['days_in_cycle'], 2);

        return [...$base, 'mode' => 'upgrade', 'cost' => $cost, 'pay' => max(0, round($cost - $cur['credit'], 2)), 'expires_at' => $ws->plan_expires_at->toIso8601String(),
            'next_renewal' => ['date' => $ws->plan_expires_at->toIso8601String(), 'amount' => $newPrice],
            'lines' => [['label' => __(':plan for the :n days left of this cycle', ['plan' => $new->name, 'n' => $cur['days_left']]), 'amount' => $cost], $creditLine]];
    }

    /** A downgrade waits for the next renewal: from then on the workspace is on the cheaper plan. */
    public static function applyScheduled(): int
    {
        $n = 0;
        Workspace::withoutGlobalScopes()->whereNotNull('scheduled_plan')->where('plan_expires_at', '<=', now())->each(function (Workspace $ws) use (&$n) {
            $plan = Plan::find((int) ($ws->scheduled_plan['plan_id'] ?? 0));
            $ws->forceFill(['plan_id' => $plan?->id ?? $ws->plan_id, 'scheduled_plan' => null])->save();
            Audit::log('billing.downgrade_applied', $ws, ['plan_id' => $plan?->id], workspaceId: $ws->id);
            $n++;
        });

        return $n;
    }

    public static function at(?string $iso): ?Carbon
    {
        return $iso ? Carbon::parse($iso) : null;
    }
}
