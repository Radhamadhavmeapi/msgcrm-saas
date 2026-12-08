<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Workspace;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Audit;
use App\Support\Billing\Billing;
use App\Support\Billing\BillingException;
use App\Support\Billing\Expiry;
use App\Support\Billing\Pricing;
use App\Support\Partners\Referrals;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Payment review queue (UPI / bank), history, and manual payments. Reseller payments are reviewed by the reseller (§17) but visible here. */
class PaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString() ?: 'review';
        $q = Payment::withoutGlobalScopes()->with(['plan:id,name', 'invoice:id,payment_id,number', 'documents:id,payment_id,number,type,cancelled_at'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', '%'.$request->string('search').'%')->orWhereIn('workspace_id', Workspace::where('name', 'like', '%'.$request->string('search').'%')->pluck('id'))))
            ->latest('id');

        $page = $q->paginate(25)->withQueryString();
        $names = Workspace::whereIn('id', collect($page->items())->pluck('workspace_id'))->pluck('name', 'id');

        return Inertia::render('admin/payments', [
            'payments' => $page->through(fn (Payment $p) => [
                ...$p->only(['id', 'workspace_id', 'reseller_id', 'purpose', 'subtotal', 'discount', 'tax', 'total', 'method', 'status', 'reference', 'notes', 'reject_reason', 'created_at', 'reviewed_at']),
                'workspace' => $names[$p->workspace_id] ?? '#'.$p->workspace_id,
                'label' => $p->describe(),
                'has_proof' => (bool) $p->proof_path,
                'proof_type' => $p->proof_path ? (str_ends_with(strtolower($p->proof_path), '.pdf') ? 'pdf' : 'image') : null,
                'plan' => $p->plan?->name,
                'interval' => $p->interval,
                // Review help: the same UTR / reference already used on another payment?
                'duplicate_reference' => $p->reference && in_array($p->status, ['review', 'pending'], true)
                    ? Payment::withoutGlobalScopes()->where('reference', $p->reference)->whereKeyNot($p->id)->whereIn('status', ['approved', 'review', 'pending'])->exists() : false,
                'history' => in_array($p->status, ['review', 'pending'], true) ? [
                    'approved' => Payment::withoutGlobalScopes()->where('workspace_id', $p->workspace_id)->where('status', 'approved')->count(),
                    'rejected' => Payment::withoutGlobalScopes()->where('workspace_id', $p->workspace_id)->where('status', 'rejected')->count(),
                ] : null,
                'invoice' => $p->invoice?->only(['id', 'number']),
                'documents' => $p->documents->map(fn ($d) => ['id' => $d->id, 'number' => $d->number, 'type' => $d->type, 'cancelled' => $d->cancelled_at !== null])->all(),
                'paid_at' => $p->paid_at?->toIso8601String(),
                'manual_method' => $p->meta['manual_method'] ?? null,
                'gst_mode' => $p->meta['gst_mode'] ?? ((float) $p->tax > 0 ? 'add' : 'none'),
            ]),
            'counts' => Payment::withoutGlobalScopes()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            'revenue' => ['month' => (float) Payment::withoutGlobalScopes()->where('status', 'approved')->where('purpose', '!=', 'wallet')->where('reviewed_at', '>=', now()->startOfMonth())->sum('total')],
            'filters' => ['status' => $status, 'search' => $request->string('search')->toString()],
            'methods' => [
                ['key' => 'razorpay', 'enabled' => (bool) Settings::get('payments.razorpay.enabled'), 'configured' => (bool) Settings::get('payments.razorpay.key_id')],
                ['key' => 'upi', 'enabled' => (bool) Settings::get('payments.upi.enabled'), 'configured' => (bool) Settings::get('payments.upi.vpa')],
                ['key' => 'bank', 'enabled' => (bool) Settings::get('payments.bank.enabled'), 'configured' => (bool) Settings::get('payments.bank.ifsc')],
                ['key' => 'manual', 'enabled' => (bool) Settings::get('payments.manual.enabled'), 'configured' => true],
            ],
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name', 'price', 'price_yearly']),
            'workspaces' => Workspace::orderBy('name')->limit(500)->get(['id', 'name']),
        ]);
    }

    public function approve(Request $request, int $payment): RedirectResponse
    {
        $p = Payment::withoutGlobalScopes()->whereIn('status', ['pending', 'review'])->findOrFail($payment);
        Billing::approve($p, $request->user(), $request->string('reference')->toString() ?: null);

        return back()->with('success', __('Payment approved and applied.'));
    }

    public function reject(Request $request, int $payment): RedirectResponse
    {
        $p = Payment::withoutGlobalScopes()->findOrFail($payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        Billing::reject($p, $request->user(), $data['reason']);

        return back()->with('success', __('Payment rejected. The customer was told why.'));
    }

    /** Record a refund made outside the app (the plan is not changed). Reverses any referral commission on it. */
    public function refund(Request $request, int $payment): RedirectResponse
    {
        $p = Payment::withoutGlobalScopes()->where('status', 'approved')->findOrFail($payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $p->forceFill(['status' => 'refunded', 'notes' => trim(($p->notes ? $p->notes."\n" : '').'Refunded: '.$data['reason'])])->save();
        Referrals::reverse($p, $request->user());
        Audit::log('billing.payment_refunded', $p, ['reason' => $data['reason']], actor: $request->user());
        PlatformEvents::refund($p, $request->user(), $data['reason']);

        return back()->with('success', __('Payment marked as refunded. Any referral commission on it was reversed.'));
    }

    public function proof(int $payment): StreamedResponse
    {
        $p = Payment::withoutGlobalScopes()->whereNotNull('proof_path')->findOrFail($payment);
        abort_unless(Storage::disk('local')->exists($p->proof_path), 404);

        return Storage::disk('local')->response($p->proof_path, null, ['Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'", 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Record an offline payment (cash, cheque, …) and apply it right away. */
    /**
     * Money received outside the app: base amount + GST mode (add 18% / includes GST / no GST), payment date,
     * method and reference. The customer gets the invoice only when "Send invoice to customer" is ticked.
     */
    public function manual(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer', 'exists:workspaces,id'],
            'purpose' => ['required', Rule::in(['plan', 'wallet'])],
            'plan_id' => ['required_if:purpose,plan', 'nullable', 'integer'],
            'interval' => ['nullable', Rule::in(['month', 'year'])],
            'base' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'gst' => ['required', Rule::in(['add', 'includes', 'none'])],
            'paid_at' => ['required', 'date', 'before_or_equal:tomorrow'],
            'method' => ['required', Rule::in(Billing::MANUAL_METHODS)],
            'reference' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'send_invoice' => ['boolean'],
        ]);
        $ws = Workspace::findOrFail($data['workspace_id']);

        try {
            $quote = Pricing::quote($ws, ['purpose' => $data['purpose'], 'plan_id' => $data['plan_id'] ?? null, 'interval' => $data['interval'] ?? 'month', 'amount' => $data['base']]);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['plan_id' => $e->getMessage()]);
        }
        $amounts = Billing::manualAmounts((float) $data['base'], $data['gst'], (float) ($quote['gst_rate'] ?: 18));
        $quote = [...$quote, ...$amounts, 'discount' => 0.0, 'coupon_id' => null, 'change' => null];
        $p = Billing::create($ws, null, $quote, 'manual', [
            'reference' => $data['reference'], 'notes' => $data['notes'] ?? null,
            'paid_at' => Carbon::parse($data['paid_at'], Expiry::TZ)->setTimeFrom(now(Expiry::TZ)),
            'meta' => ['manual_method' => $data['method'], 'gst_mode' => $data['gst']],
        ]);
        $send = $request->boolean('send_invoice');
        Billing::approve($p, $request->user(), null, $send);
        Audit::log('billing.manual_payment', $p, ['base' => (float) $data['base'], 'gst' => $data['gst'], 'method' => $data['method'], 'sent_to_customer' => $send], actor: $request->user(), workspaceId: $ws->id);

        return back()->with('success', $send ? __('Manual payment recorded and applied. The customer was sent the invoice.') : __('Manual payment recorded and applied. Nothing was sent to the customer.'));
    }

    /** Correct a payment. An issued invoice gets a credit note plus a new corrected invoice (never overwritten). */
    public function update(Request $request, int $payment): RedirectResponse
    {
        $p = Payment::withoutGlobalScopes()->where('status', 'approved')->findOrFail($payment);
        $data = $request->validate([
            'base' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'gst' => ['required_with:base', 'nullable', Rule::in(['add', 'includes', 'none'])],
            'paid_at' => ['nullable', 'date', 'before_or_equal:tomorrow'],
            'method' => ['nullable', Rule::in(Billing::MANUAL_METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        Billing::correct($p, array_filter($data, fn ($v) => $v !== null), $request->user());

        return back()->with('success', __('Payment corrected. If an invoice was issued, it got a credit note and a new invoice.'));
    }

    /** Delete = void with a credit note for its invoice; the record stays for the audit trail. */
    public function destroy(Request $request, int $payment): RedirectResponse
    {
        $p = Payment::withoutGlobalScopes()->whereIn('status', ['approved', 'pending', 'review'])->findOrFail($payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        Billing::void($p, $request->user(), $data['reason']);

        return back()->with('success', __('Payment deleted. Its invoice was cancelled with a credit note.'));
    }
}
