<?php

namespace App\Support\Billing;

use App\Models\Coupon;
use App\Models\PartnerCharge;
use App\Models\Plan;
use App\Models\Workspace;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Support\Carbon;

/**
 * Quotes a purchase: lines, coupon discount and Indian GST (CGST+SGST inside the seller's state,
 * IGST otherwise). Wallet top-ups are advance payments: no GST and no invoice (the invoice is
 * issued when the wallet pays for a plan or add-on).
 */
class Pricing
{
    /**
     * @param  array{purpose: string, plan_id?: int|null, interval?: string|null, addons?: array<string, int>|null, coupon?: string|null, amount?: float|int|null}  $in
     * @return array{purpose: string, plan_id: int|null, interval: string|null, addons: array<string, int>|null, lines: list<array{label: string, amount: float}>, subtotal: float, discount: float, coupon_id: int|null, coupon_error: string|null, cgst: float, sgst: float, igst: float, tax: float, total: float, gst_rate: float, currency: string}
     */
    public static function quote(Workspace $ws, array $in): array
    {
        $purpose = $in['purpose'];
        $lines = [];
        $plan = null;
        $interval = null;
        $addons = null;
        $change = null;

        if ($purpose === 'plan') {
            $plan = self::plans($ws)->firstWhere('id', (int) ($in['plan_id'] ?? 0)) ?? throw new BillingException('plan_unavailable', __('This plan is not available.'));
            $interval = ($in['interval'] ?? 'month') === 'year' && $plan->price_yearly !== null ? 'year' : 'month';
            $price = (float) ($interval === 'year' ? $plan->price_yearly : $plan->price);
            // Mid-cycle change from a paid plan: prorated upgrade, monthly -> yearly with credit, or a downgrade at renewal.
            $change = Proration::change($ws, $plan, $interval);
            if ($change && $change['mode'] === 'downgrade') {
                throw new BillingException('downgrade', __('A smaller plan starts at your next renewal (:date), with no refund. You keep your current plan until then.', ['date' => Time::date(Carbon::parse($change['expires_at']), 'Asia/Kolkata') ?? '']));
            }
            $lines = $change ? $change['lines'] : [['label' => $plan->name.' — '.($interval === 'year' ? __('12 months') : __('1 month')), 'amount' => $price]];
        } elseif ($purpose === 'addon') {
            $addons = array_filter(['extra_numbers' => max(0, (int) ($in['addons']['extra_numbers'] ?? 0)), 'extra_messages' => max(0, (int) ($in['addons']['extra_messages'] ?? 0))]);
            $np = (float) Settings::get('billing.addon_number_price');
            $mp = (float) Settings::get('billing.addon_messages_price');
            if (! $addons || (isset($addons['extra_numbers']) && $np <= 0) || (isset($addons['extra_messages']) && $mp <= 0)) {
                throw new BillingException('addon_unavailable', __('This add-on is not sold right now.'));
            }
            if (isset($addons['extra_numbers'])) {
                $addons['extra_numbers'] = min(50, $addons['extra_numbers']);
                $lines[] = ['label' => __(':n extra WhatsApp numbers (until renewal)', ['n' => $addons['extra_numbers']]), 'amount' => $addons['extra_numbers'] * $np];
            }
            if (isset($addons['extra_messages'])) {
                $packs = (int) ceil(min(10_000_000, $addons['extra_messages']) / 1000);
                $addons['extra_messages'] = $packs * 1000;
                $lines[] = ['label' => __(':n extra messages per month (until renewal)', ['n' => number_format($addons['extra_messages'])]), 'amount' => $packs * $mp];
            }
        } elseif ($purpose === 'partner') {
            // A partner paying its pending charges (wholesale, partner fee, add-ons). The controller checks they are the partner's own.
            $charges = PartnerCharge::whereIn('id', (array) ($in['charge_ids'] ?? []))->where('reseller_id', (int) ($in['reseller_id'] ?? 0))->where('status', 'pending')->where('amount', '>', 0)->get();
            if ($charges->isEmpty()) {
                throw new BillingException('nothing_due', __('There is nothing to pay.'));
            }
            foreach ($charges as $c) {
                $lines[] = ['label' => $c->description.($c->discount_pct ? ' (−'.$c->discount_pct.'%)' : ''), 'amount' => (float) $c->amount];
            }
            $addons = ['charge_ids' => $charges->pluck('id')->all()];
        } elseif ($purpose === 'wallet') {
            $amount = round((float) ($in['amount'] ?? 0), 2);
            $min = (float) (Settings::get('billing.wallet_min_topup') ?: 100);
            if ($amount < $min || $amount > 500000) {
                throw new BillingException('amount_invalid', __('Top up between :min and 5,00,000.', ['min' => number_format($min)]));
            }
            $lines[] = ['label' => __('Wallet top-up'), 'amount' => $amount];
        } else {
            throw new BillingException('purpose_invalid', 'Unknown purchase.');
        }

        $subtotal = max(0, round(array_sum(array_column($lines, 'amount')), 2));
        $discount = 0.0;
        $couponId = null;
        $couponError = null;

        if (! in_array($purpose, ['wallet', 'partner'], true) && filled($in['coupon'] ?? null)) {
            $coupon = Coupon::where('code', strtoupper(trim((string) $in['coupon'])))
                ->where(fn ($q) => $q->whereNull('reseller_id')->when($ws->reseller_id, fn ($q) => $q->orWhere('reseller_id', $ws->reseller_id)))
                ->orderByDesc('reseller_id')->first();
            $couponError = ! $coupon ? 'not_found' : $coupon->problem($plan?->id, $ws);
            if ($coupon && ! $couponError) {
                $discount = $coupon->discountOn($subtotal);
                $couponId = $coupon->id;
            }
        }

        $taxable = round($subtotal - $discount, 2);
        $cfg = $purpose === 'partner' ? PaymentConfig::platform() : PaymentConfig::for($ws);
        $rate = $purpose === 'wallet' ? 0.0 : (float) ($cfg->seller['gst_rate'] ?? Settings::get('billing.gst_rate') ?? 18);
        $tax = round($taxable * $rate / 100, 2);
        $intra = self::intraState($ws, $cfg);
        $cgst = $intra ? round($tax / 2, 2) : 0.0;
        $sgst = $intra ? round($tax - $cgst, 2) : 0.0;

        return [
            'purpose' => $purpose, 'plan_id' => $plan?->id, 'interval' => $interval, 'addons' => $addons,
            'lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'coupon_id' => $couponId, 'coupon_error' => $couponError,
            'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $intra ? 0.0 : $tax, 'tax' => $tax,
            'total' => round($taxable + $tax, 2), 'gst_rate' => $rate, 'currency' => 'INR', 'change' => $change,
        ];
    }

    /** Plans the workspace can buy: the platform's public plans, or its reseller's. */
    public static function plans(Workspace $ws)
    {
        return Plan::where('is_active', true)->where('is_public', true)
            ->when($ws->reseller_id && Plan::where('reseller_id', $ws->reseller_id)->where('is_active', true)->exists(),
                fn ($q) => $q->where('reseller_id', $ws->reseller_id), fn ($q) => $q->whereNull('reseller_id'))
            ->orderBy('sort')->orderBy('price')->get();
    }

    /** Same state as the seller (or buyer state unknown) means CGST + SGST; otherwise IGST. */
    public static function intraState(Workspace $ws, ?PaymentConfig $cfg = null): bool
    {
        $seller = (string) (($cfg ?? PaymentConfig::for($ws))->seller['state_code'] ?? '');
        $buyer = (string) ($ws->billing_profile['state_code'] ?? '');

        return $buyer === '' || $seller === '' || $buyer === $seller;
    }
}
