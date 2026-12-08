<?php

namespace App\Support\Billing;

use App\Jobs\StartJourney;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\ResellerLedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Audit;
use App\Support\Branding\BrandContext;
use App\Support\Marketing\LeadFunnel;
use App\Support\Partners\Partners;
use App\Support\Partners\Referrals;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Time;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Creates payments from quotes, approves/rejects them, applies the purchase and issues GST invoices. */
class Billing
{
    /** @param array<string, mixed> $quote from Pricing::quote */
    public static function create(Workspace $ws, ?User $user, array $quote, string $method, array $extra = []): Payment
    {
        // Admins and partners record payments for other workspaces: create it inside that workspace.
        return app(CurrentWorkspace::class)->runAs($ws, fn () => Payment::withoutGlobalScopes()->create([
            'workspace_id' => $ws->id, 'reseller_id' => $ws->reseller_id, 'collected_by_reseller' => $quote['purpose'] !== 'partner' && $method !== 'wallet' && $method !== 'manual' ? PaymentConfig::for($ws)->byReseller() : (bool) ($extra['collected_by_reseller'] ?? false), 'user_id' => $user?->id,
            'purpose' => $quote['purpose'], 'plan_id' => $quote['plan_id'], 'interval' => $quote['interval'], 'addons' => $quote['addons'],
            'coupon_id' => $quote['coupon_id'], 'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'tax' => $quote['tax'],
            'total' => $quote['total'], 'currency' => 'INR', 'method' => $method, 'status' => 'pending',
            'meta' => ($quote['change'] ?? null) ? ['proration' => $quote['change'], 'lines' => $quote['lines']] : null, ...$extra,
        ]));
    }

    /** Idempotent: a payment is applied exactly once. */
    /** @param bool $notifyCustomer false: a manual payment recorded without "Send invoice to customer" (no message, no thank-you journey). */
    public static function approve(Payment $payment, ?User $reviewer = null, ?string $reference = null, bool $notifyCustomer = true): Payment
    {
        // Applying it writes the invoice and wallet rows of the payment's workspace, not the reviewer's.
        $ws = Workspace::withoutGlobalScopes()->find($payment->workspace_id);

        return $ws ? app(CurrentWorkspace::class)->runAs($ws, fn () => self::applyApproval($payment, $reviewer, $reference, $notifyCustomer)) : self::applyApproval($payment, $reviewer, $reference, $notifyCustomer);
    }

    private static function applyApproval(Payment $payment, ?User $reviewer, ?string $reference, bool $notifyCustomer = true): Payment
    {
        $applied = DB::transaction(function () use ($payment, $reviewer, $reference) {
            $p = Payment::withoutGlobalScopes()->whereKey($payment->id)->lockForUpdate()->first();
            if ($p->status === 'approved') {
                return false;
            }

            $ws = Workspace::whereKey($p->workspace_id)->lockForUpdate()->first();
            self::apply($ws, $p);
            if ($p->coupon_id) {
                Coupon::whereKey($p->coupon_id)->increment('used');
            }
            $p->forceFill(['status' => 'approved', 'reviewed_by' => $reviewer?->id, 'reviewed_at' => now(), 'paid_at' => $p->paid_at ?? now(), 'reference' => $reference ?? $p->reference, 'reject_reason' => null])->save();

            if ($p->purpose !== 'wallet' && (float) $p->total > 0) {
                self::invoice($ws, $p);
            }

            // Legacy resellers (no partner plan): commission on payments the platform collected from their customers.
            // Partner plans don't use this: they pay us wholesale and bill their customers themselves (docs/PARTNERS.md).
            if ($ws->reseller_id && ! $p->collected_by_reseller && ! in_array($p->purpose, ['wallet', 'partner'], true) && $p->method !== 'wallet' && (float) $p->total > 0
                && ($reseller = Reseller::find($ws->reseller_id)) && ! $reseller->isPartner() && (float) $reseller->commission_rate > 0) {
                ResellerLedgerEntry::record($reseller, 'commission', (float) $p->total * (float) $reseller->commission_rate / 100,
                    __('Commission :rate% on payment #:id (:workspace)', ['rate' => (float) $reseller->commission_rate, 'id' => $p->id, 'workspace' => $ws->name]), $p->id, $reviewer?->id);
            }

            Audit::log('billing.payment_approved', $p, ['total' => (string) $p->total, 'method' => $p->method, 'purpose' => $p->purpose], actor: $reviewer, workspaceId: $ws->id);

            return true;
        });

        $payment->refresh();
        if ($applied) {
            $ws = Workspace::with('plan', 'owner')->find($payment->workspace_id);
            rescue(fn () => LeadFunnel::onPayment($payment)); // Meta "Purchase" for marketing-site leads
            rescue(fn () => Referrals::onPaymentApproved($payment->fresh())); // referral commission (20% before GST, 12 months)
            PlatformEvents::paymentApproved($payment); // admin alert: first payment / subscription
            if (! $notifyCustomer) {
                return $payment;
            }
            rescue(fn () => StartJourney::dispatch('paid', $payment->id)->afterCommit()); // customer journey J9 (thank you)
            self::notify($ws, 'payment_approved', ['amount' => self::money($payment->total), 'plan' => $ws->plan?->name ?? $payment->describe(), 'expires_at' => Time::full($ws->plan_expires_at, Time::zone($ws)) ?? '—', 'workspace' => $ws->name]);
        }

        return $payment;
    }

    public static function reject(Payment $payment, User $reviewer, string $reason): void
    {
        abort_unless(in_array($payment->status, ['pending', 'review'], true), 422, __('Only pending payments can be rejected.'));
        $payment->forceFill(['status' => 'rejected', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'reject_reason' => $reason])->save();
        Audit::log('billing.payment_rejected', $payment, ['reason' => $reason], actor: $reviewer, workspaceId: $payment->workspace_id);
        $ws = Workspace::with('owner')->find($payment->workspace_id);
        self::notify($ws, 'payment_rejected', ['amount' => self::money($payment->total), 'method' => strtoupper($payment->method), 'reference' => $payment->reference ?? '—', 'reason' => $reason, 'workspace' => $ws->name]);
    }

    /** Pay a plan/add-on from the wallet balance: debit and approve in one go. */
    public static function payFromWallet(Workspace $ws, User $user, array $quote): Payment
    {
        $payment = self::create($ws, $user, $quote, 'wallet');
        try {
            Wallet::for($ws)->post('debit', (float) $quote['total'], 'Payment #'.$payment->id.': '.$payment->describe(), $user, 'payment:'.$payment->id);
        } catch (\InvalidArgumentException) {
            $payment->forceFill(['status' => 'failed', 'notes' => 'Insufficient wallet balance'])->save();
            throw new BillingException('wallet_low', __('Your wallet balance is too low. Top up first or pay another way.'));
        }

        return self::approve($payment, null, 'wallet');
    }

    private static function apply(Workspace $ws, Payment $p): void
    {
        if ($p->purpose === 'partner') {
            Partners::applyPayment($p); // wholesale / partner fee / add-on charges

            return;
        }

        if ($p->purpose === 'wallet') {
            Wallet::for($ws)->post('credit', (float) $p->subtotal, 'Top-up via '.strtoupper($p->method).' (payment #'.$p->id.')', null, 'payment:'.$p->id);

            return;
        }

        if ($p->purpose === 'plan') {
            $plan = Plan::findOrFail($p->plan_id);
            $mode = $p->meta['proration']['mode'] ?? null;
            if ($mode === 'upgrade') {
                $until = $ws->plan_expires_at; // prorated upgrade: same expiry date
            } elseif ($mode === 'to_yearly') {
                $until = now()->addYear()->endOfDay(); // the yearly plan starts today
            } else {
                $from = $ws->plan_id === $plan->id && $ws->plan_expires_at?->isFuture() ? $ws->plan_expires_at->copy() : now();
                $until = ($p->interval === 'year' ? $from->addYear() : $from->addMonth())->endOfDay();
            }
            $ws->forceFill(['plan_id' => $plan->id, 'plan_expires_at' => $until, 'renewal_stage' => null, 'scheduled_plan' => null])->save();

            return;
        }

        $current = $ws->addons ?? [];
        $active = isset($current['expires_at']) && Carbon::parse($current['expires_at'])->isFuture();
        $until = $ws->plan_expires_at?->isFuture() ? $ws->plan_expires_at : now()->addMonth()->endOfDay();
        $ws->forceFill(['addons' => [
            'extra_numbers' => ($active ? (int) ($current['extra_numbers'] ?? 0) : 0) + (int) ($p->addons['extra_numbers'] ?? 0),
            'extra_messages' => ($active ? (int) ($current['extra_messages'] ?? 0) : 0) + (int) ($p->addons['extra_messages'] ?? 0),
            'expires_at' => $until->toIso8601String(),
        ]])->save();
    }

    private static function invoice(Workspace $ws, Payment $p): Invoice
    {
        return self::issue($ws, $p, 'invoice');
    }

    /** Issues a GST invoice for $p, or (type credit_note) a credit note cancelling $cancels. Issued documents are never edited. */
    private static function issue(Workspace $ws, Payment $p, string $type, ?Invoice $cancels = null): Invoice
    {
        $cfg = $p->collected_by_reseller ? PaymentConfig::for($ws) : PaymentConfig::platform();
        $year = now()->format('Y');
        $prefix = $type === 'credit_note' ? 'CN-' : (string) ($cfg->seller['invoice_prefix'] ?: 'INV-');
        $seq = Invoice::withoutGlobalScopes()->where('number', 'like', $prefix.$year.'-%')->lockForUpdate()->count() + 1;
        $number = $prefix.$year.'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
        if ($cancels) {
            // Credit note: the cancelled invoice's lines and amounts, negative.
            $cancels->forceFill(['cancelled_at' => now()])->save();
            $neg = fn ($v) => -(float) $v;

            return Invoice::withoutGlobalScopes()->create([
                'workspace_id' => $ws->id, 'reseller_id' => $cancels->reseller_id, 'payment_id' => $p->id, 'number' => $number, 'type' => 'credit_note', 'credits_invoice_id' => $cancels->id,
                'seller' => $cancels->seller, 'buyer' => $cancels->buyer,
                'lines' => array_map(fn ($l) => ['label' => $l['label'], 'amount' => -(float) $l['amount']], (array) $cancels->lines),
                'subtotal' => $neg($cancels->subtotal), 'discount' => $neg($cancels->discount), 'cgst' => $neg($cancels->cgst), 'sgst' => $neg($cancels->sgst), 'igst' => $neg($cancels->igst),
                'total' => $neg($cancels->total), 'currency' => $cancels->currency, 'issued_at' => now(),
            ]);
        }
        $profile = $ws->billing_profile ?? [];
        $quote = ['lines' => $p->meta['lines'] ?? [['label' => $p->describe(), 'amount' => (float) $p->subtotal]]]; // prorated: plan + credit lines
        $intra = (float) $p->tax > 0 && Pricing::intraState($ws, $cfg);
        $cgst = $intra ? round((float) $p->tax / 2, 2) : 0;

        return Invoice::withoutGlobalScopes()->create([
            'workspace_id' => $ws->id, 'reseller_id' => $ws->reseller_id, 'payment_id' => $p->id,
            'number' => $number, 'type' => 'invoice',
            'seller' => collect($cfg->seller)->except(['invoice_prefix', 'gst_rate'])->all(),
            'buyer' => [
                'name' => $profile['legal_name'] ?? $ws->name, 'gstin' => $profile['gstin'] ?? null, 'state_code' => $profile['state_code'] ?? null,
                'address' => $profile['address'] ?? null, 'email' => $profile['email'] ?? $ws->owner?->email,
            ],
            'lines' => [...$quote['lines'], ...((float) $p->discount > 0 ? [['label' => 'Discount'.($p->coupon ? ' ('.$p->coupon->code.')' : ''), 'amount' => -(float) $p->discount]] : [])],
            'subtotal' => $p->subtotal, 'discount' => $p->discount,
            'cgst' => $cgst, 'sgst' => $intra ? round((float) $p->tax - $cgst, 2) : 0, 'igst' => $intra ? 0 : $p->tax,
            'total' => $p->total, 'currency' => $p->currency, 'issued_at' => now(),
        ]);
    }

    public const MANUAL_METHODS = ['cash', 'upi', 'bank', 'cheque', 'card', 'other'];

    /**
     * A manual payment's amounts from the base amount and GST mode: add 18% on top, the amount already includes GST, or no GST.
     *
     * @return array{subtotal: float, tax: float, total: float}
     */
    public static function manualAmounts(float $base, string $gst, float $rate = 18.0): array
    {
        return match ($gst) {
            'add' => ['subtotal' => round($base, 2), 'tax' => round($base * $rate / 100, 2), 'total' => round($base + round($base * $rate / 100, 2), 2)],
            'includes' => ['subtotal' => $sub = round($base * 100 / (100 + $rate), 2), 'tax' => round($base - $sub, 2), 'total' => round($base, 2)],
            default => ['subtotal' => round($base, 2), 'tax' => 0.0, 'total' => round($base, 2)],
        };
    }

    /**
     * Correct a recorded payment (amounts, date, method, reference). An issued invoice is never overwritten:
     * it gets a credit note and a new corrected invoice is issued. The plan and wallet are not changed.
     *
     * @param  array{base?: float, gst?: string, paid_at?: string, method?: string, reference?: string|null, notes?: string|null}  $data
     */
    public static function correct(Payment $payment, array $data, User $admin): Payment
    {
        $ws = Workspace::withoutGlobalScopes()->findOrFail($payment->workspace_id);

        return app(CurrentWorkspace::class)->runAs($ws, fn () => DB::transaction(function () use ($payment, $data, $admin, $ws) {
            $p = Payment::withoutGlobalScopes()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $before = $p->only(['subtotal', 'tax', 'total', 'paid_at', 'reference', 'notes']) + ['method' => $p->meta['manual_method'] ?? $p->method];
            $fill = ['reference' => $data['reference'] ?? $p->reference, 'notes' => array_key_exists('notes', $data) ? $data['notes'] : $p->notes];
            if (isset($data['paid_at'])) {
                $fill['paid_at'] = Carbon::parse($data['paid_at'], Expiry::TZ)->setTimeFrom(now(Expiry::TZ));
            }
            $meta = (array) $p->meta;
            if (isset($data['method'])) {
                $meta['manual_method'] = $data['method'];
            }
            $amountsChanged = false;
            if (isset($data['base'], $data['gst'])) {
                abort_if($p->purpose === 'wallet', 422, __('A wallet top-up amount cannot be changed here. Adjust the wallet instead.'));
                $a = self::manualAmounts((float) $data['base'], $data['gst']);
                $amountsChanged = abs($a['total'] - (float) $p->total) > 0.001 || abs($a['tax'] - (float) $p->tax) > 0.001;
                $fill += ['subtotal' => $a['subtotal'] + (float) $p->discount, 'tax' => $a['tax'], 'total' => $a['total']];
                $meta['gst_mode'] = $data['gst'];
                if ($amountsChanged) {
                    unset($meta['lines']); // the corrected invoice shows the corrected amount on one line
                }
            }
            $p->forceFill([...$fill, 'meta' => $meta ?: null])->save();

            $docs = [];
            if ($amountsChanged && ($old = $p->invoice()->first())) {
                $docs['credit_note'] = self::issue($ws, $p, 'credit_note', $old)->number;
                $docs['invoice'] = (float) $p->total > 0 ? self::issue($ws, $p, 'invoice')->number : null;
            }
            $after = $p->only(['subtotal', 'tax', 'total', 'paid_at', 'reference', 'notes']) + ['method' => $meta['manual_method'] ?? $p->method];
            Audit::log('billing.payment_corrected', $p, ['before' => $before, 'after' => $after, 'documents' => $docs], actor: $admin, workspaceId: $ws->id);

            return $p;
        }));
    }

    /** Delete = void: the payment stays on record, its invoice gets a credit note. The plan is not changed. */
    public static function void(Payment $payment, User $admin, string $reason): Payment
    {
        abort_if($payment->purpose === 'wallet' && $payment->status === 'approved', 422, __('A wallet top-up cannot be deleted here. Adjust the wallet instead.'));
        $ws = Workspace::withoutGlobalScopes()->findOrFail($payment->workspace_id);

        return app(CurrentWorkspace::class)->runAs($ws, fn () => DB::transaction(function () use ($payment, $admin, $reason, $ws) {
            $p = Payment::withoutGlobalScopes()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $cn = ($old = $p->invoice()->first()) ? self::issue($ws, $p, 'credit_note', $old)->number : null;
            $p->forceFill(['status' => 'void', 'notes' => trim(($p->notes ? $p->notes."\n" : '').'Deleted: '.$reason)])->save();
            Audit::log('billing.payment_deleted', $p, ['reason' => $reason, 'total' => (string) $p->total, 'credit_note' => $cn], actor: $admin, workspaceId: $ws->id);

            return $p;
        }));
    }

    /** Downgrades wait for the next renewal (no refund); the plan switches when the current one ends. */
    public static function scheduleDowngrade(Workspace $ws, User $user, Plan $plan, string $interval): void
    {
        $ws->forceFill(['scheduled_plan' => ['plan_id' => $plan->id, 'name' => $plan->name, 'interval' => $interval, 'at' => $ws->plan_expires_at?->toIso8601String()]])->save();
        Audit::log('billing.downgrade_scheduled', $ws, ['plan_id' => $plan->id, 'interval' => $interval], actor: $user, workspaceId: $ws->id);
    }

    /** @param array<string, scalar|null> $vars */
    public static function notify(?Workspace $ws, string $template, array $vars): void
    {
        if (! $ws?->owner) {
            return;
        }
        try {
            // Reseller customers get the reseller's brand (name, support email, domain).
            BrandContext::forWorkspace($ws, fn () => $ws->owner->notify(new BillingNotification($template, $vars)));
        } catch (Throwable $e) {
            report($e); // mail not configured yet must not break billing
        }
    }

    public static function money(float|string|null $amount): string
    {
        return '₹'.number_format((float) $amount, 2);
    }
}
