<?php

namespace App\Support\Partners;

use App\Models\PartnerPayout;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Audit;
use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Referral programme: every partner has a code (https://msgcrm.in/?ref=CODE → /register?ref=CODE). The sign-up is
 * attributed once and locked. The partner earns 20% of each payment the referred customer makes (before GST) in the
 * 12 months after their first payment; a refund reverses it. No commission on customers the partner bills itself.
 * Commission and payouts live in the existing reseller ledger; resellers.commission_balance mirrors its balance.
 */
class Referrals
{
    public static function partnerForCode(?string $code): ?Reseller
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '' || ! preg_match('/^[A-Z0-9]{4,16}$/', $code)) {
            return null;
        }
        $r = Reseller::where('referral_code', $code)->first();

        return $r && $r->isPartner() && $r->isActive() ? $r : null;
    }

    /** At sign-up. Locked once set; never for the partner's own (partner-billed) customers or the partner's own login. */
    public static function attribute(User $user, ?string $code): bool
    {
        $r = self::partnerForCode($code);
        if (! $r || $user->referred_by_reseller_id || $user->reseller_id === $r->id || $r->owner_user_id === $user->id) {
            return false;
        }
        $user->forceFill(['referred_by_reseller_id' => $r->id, 'referred_at' => now()])->save();
        Audit::log('partner.referral_attributed', $user, ['reseller_id' => $r->id]);

        return true;
    }

    /** Billing::approve hook. */
    public static function onPaymentApproved(Payment $p): void
    {
        if (in_array($p->purpose, ['wallet', 'partner'], true) || $p->method === 'wallet' || $p->collected_by_reseller || (float) $p->subtotal <= 0) {
            return;
        }
        $ws = Workspace::withoutGlobalScopes()->with('owner')->find($p->workspace_id);
        $owner = $ws?->owner;
        $r = $owner?->referred_by_reseller_id ? Reseller::find($owner->referred_by_reseller_id) : null;
        if (! $ws || ! $r || ! $r->isPartner() || $ws->reseller_id === $r->id) {
            return; // no double-dipping: the partner bills its own customers
        }
        // The 12 months run from the first payment ever made (a later refund doesn't restart them).
        $first = Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->whereIn('status', ['approved', 'refunded'])->whereNotIn('purpose', ['wallet', 'partner'])->min('reviewed_at') ?? $p->reviewed_at ?? now();
        if (now()->gt(Carbon::parse($first)->addMonths((int) (Settings::get('partners.referral_months') ?? 12)))) {
            return;
        }
        if (ResellerLedgerEntry::where('reseller_id', $r->id)->where('payment_id', $p->id)->where('type', 'commission')->exists()) {
            return;
        }
        $base = round((float) $p->subtotal - (float) $p->discount, 2);
        $amount = round($base * (int) (Settings::get('partners.referral_rate') ?? 20) / 100, 2);
        if ($amount > 0) {
            self::record($r, 'commission', $amount, __('Referral commission :rate% on payment #:id (:ws)', ['rate' => Settings::get('partners.referral_rate') ?? 20, 'id' => $p->id, 'ws' => $ws->name]), $p->id);
        }
    }

    /** A refunded payment reverses its commission. */
    public static function reverse(Payment $p, ?User $by = null): void
    {
        foreach (ResellerLedgerEntry::where('payment_id', $p->id)->where('type', 'commission')->where('amount', '>', 0)->get() as $e) {
            if (ResellerLedgerEntry::where('payment_id', $p->id)->where('type', 'debit')->where('reseller_id', $e->reseller_id)->exists()) {
                continue;
            }
            self::record(Reseller::find($e->reseller_id), 'debit', -(float) $e->amount, __('Commission reversed: payment #:id refunded', ['id' => $p->id]), $p->id, $by?->id);
        }
    }

    public static function record(Reseller $r, string $type, float $amount, string $description, ?int $paymentId = null, ?int $by = null): ResellerLedgerEntry
    {
        return DB::transaction(function () use ($r, $type, $amount, $description, $paymentId, $by) {
            Reseller::whereKey($r->id)->lockForUpdate()->first();
            $e = ResellerLedgerEntry::record($r, $type, $amount, $description, $paymentId, $by);
            Reseller::whereKey($r->id)->update(['commission_balance' => $e->balance_after]);

            return $e;
        });
    }

    public static function balance(Reseller $r): float
    {
        return (float) (ResellerLedgerEntry::where('reseller_id', $r->id)->latest('id')->value('balance_after') ?? 0);
    }

    /** What the partner can still ask for: balance minus open requests. */
    public static function available(Reseller $r): float
    {
        return round(self::balance($r) - (float) PartnerPayout::where('reseller_id', $r->id)->where('status', 'requested')->sum('amount'), 2);
    }

    public static function requestPayout(Reseller $r, User $by, string $method, string $details): PartnerPayout
    {
        $min = (float) (Settings::get('partners.payout_min') ?? 1000);
        $amount = self::available($r);
        abort_if($amount < $min, 422, __('You can request a payout from :min.', ['min' => '₹'.number_format($min)]));

        $p = PartnerPayout::create(['reseller_id' => $r->id, 'amount' => $amount, 'method' => $method, 'details' => $details, 'status' => 'requested', 'requested_by' => $by->id]);
        Audit::log('partner.payout_requested', $p, ['amount' => $amount]);
        AdminAlerts::fire('partner_payout', ['partner' => $r->name, 'amount' => '₹'.number_format($amount, 2), 'method' => strtoupper($method)],
            [['Partner', $r->name], ['Amount', '₹'.number_format($amount, 2)], ['Method', strtoupper($method)], ['Requested by', $by->name]], '/admin/partners?tab=payouts');

        return $p;
    }

    public static function markPaid(PartnerPayout $p, User $admin, string $reference): void
    {
        abort_unless($p->status === 'requested', 422);
        DB::transaction(function () use ($p, $admin, $reference) {
            self::record($p->reseller, 'payout', -(float) $p->amount, __('Payout #:id paid (:method :ref)', ['id' => $p->id, 'method' => strtoupper($p->method), 'ref' => $reference]), null, $admin->id);
            $p->forceFill(['status' => 'paid', 'reference' => $reference, 'processed_by' => $admin->id, 'processed_at' => now()])->save();
        });
        Audit::log('partner.payout_paid', $p, ['amount' => (string) $p->amount, 'reference' => $reference], actor: $admin);
    }

    public static function reject(PartnerPayout $p, User $admin, string $note): void
    {
        abort_unless($p->status === 'requested', 422);
        $p->forceFill(['status' => 'rejected', 'note' => $note, 'processed_by' => $admin->id, 'processed_at' => now()])->save();
        Audit::log('partner.payout_rejected', $p, ['note' => $note], actor: $admin);
    }
}
