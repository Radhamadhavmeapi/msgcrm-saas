<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Wallet;
use App\Models\Workspace;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Audit;
use App\Support\Billing\Billing;
use App\Support\Billing\BillingException;
use App\Support\Billing\Expiry;
use App\Support\Billing\InvoicePdf;
use App\Support\Billing\PaymentConfig;
use App\Support\Billing\Pricing;
use App\Support\Billing\Proration;
use App\Support\Billing\Razorpay;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Customer billing: plan & usage, checkout (Razorpay / UPI / bank / wallet), add-ons, wallet, invoices. */
class BillingController extends Controller
{
    /**
     * Follow-up links ({{payment_link}}) open checkout straight away: ?ws= switches to the person's own workspace
     * (only one they belong to), ?plan= opens checkout for that plan and ?coupon= pre-fills the code (checked again
     * by the quote and at checkout).
     */
    public function index(Request $request, CurrentWorkspace $current): Response|RedirectResponse
    {
        if ($request->filled('ws') && (int) $request->query('ws') !== $current->id()) {
            $target = Workspace::withoutGlobalScopes()->find((int) $request->query('ws'));
            if ($target && $request->user()->can('view', $target)) {
                $request->user()->switchWorkspace($target);
            }

            return redirect()->to('/billing'.(($q = http_build_query($request->only(['plan', 'coupon']))) ? '?'.$q : ''));
        }
        $ws = $current->get(); // viewing needs billing.view (workspace middleware); paying needs billing.manage
        $wallet = Wallet::for($ws);

        return Inertia::render('billing/index', [
            'subscription' => ['scheduled_plan' => $ws->scheduled_plan, 'plan_id' => $ws->plan_id, 'plan' => $ws->plan?->only(['id', 'name']), 'expires_at' => $ws->plan_expires_at?->toIso8601String(), 'days_left' => Expiry::daysLeft($ws->plan_expires_at), 'state' => $ws->billingState(), 'grace_ends_at' => $ws->graceEndsAt()?->toIso8601String(), 'addons' => $ws->addons, 'profile' => $ws->billing_profile ?? (object) []],
            'limits' => $ws->planLimits(),
            'usage' => Usage::for($ws),
            'plans' => Pricing::plans($ws)->map(fn ($p) => $p->only(['id', 'name', 'price', 'price_yearly', 'max_numbers', 'max_messages_month', 'max_contacts', 'max_storage_mb', 'max_agents', 'max_flows', 'features'])),
            'wallet' => ['balance' => (float) $wallet->balance, 'transactions' => $wallet->transactions()->latest('id')->limit(20)->get(['id', 'type', 'amount', 'balance_after', 'description', 'created_at'])],
            'payments' => Payment::with('plan:id,name')->latest('id')->limit(30)->get()->map(fn (Payment $p) => [...$p->only(['id', 'purpose', 'total', 'method', 'status', 'reference', 'reject_reason', 'created_at']), 'label' => $p->describe(), 'invoice_id' => $p->invoice?->id, 'documents' => $p->documents()->get(['id', 'number', 'type'])->map(fn ($d) => $d->only(['id', 'number', 'type']))->all()]),
            'methods' => PaymentConfig::for($ws)->public(),
            'addonPrices' => ['number' => (int) Settings::get('billing.addon_number_price'), 'messages' => (int) Settings::get('billing.addon_messages_price')],
            'walletMin' => (int) (Settings::get('billing.wallet_min_topup') ?: 100),
            'gstRate' => (int) (Settings::get('billing.gst_rate') ?? 18),
            'prefill' => ['plan' => $request->integer('plan') ?: null, 'coupon' => preg_match('/^[A-Za-z0-9_-]{1,32}$/', (string) $request->query('coupon')) ? strtoupper((string) $request->query('coupon')) : null],
        ]);
    }

    public function quote(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $this->authorize('billing', $current->get());

        try {
            return response()->json(Pricing::quote($current->get(), $this->purchase($request)));
        } catch (BillingException $e) {
            return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason], 422);
        }
    }

    public function checkout(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $ws = $current->get();
        $this->authorize('billing', $ws);
        $method = $request->validate(['method' => ['required', Rule::in(['razorpay', 'upi', 'bank', 'wallet'])]])['method'];

        try {
            $in = $this->purchase($request);
            if ($in['purpose'] === 'partner') {
                // Only the partner's owner pays partner charges, always to the platform (never the wallet).
                $reseller = $request->user()->ownedReseller ?? abort(403);
                abort_if($method === 'wallet', 422, __('Pay partner charges by Razorpay, UPI or bank transfer.'));
                $in['reseller_id'] = $reseller->id;
            }
            $quote = Pricing::quote($ws, $in);
            if ($quote['coupon_error']) {
                throw new BillingException('coupon', __('That coupon cannot be used.'));
            }
            if ($method === 'wallet') {
                abort_if($quote['purpose'] === 'wallet', 422);
                $p = Billing::payFromWallet($ws, $request->user(), $quote);

                return response()->json(['payment_id' => $p->id, 'status' => $p->status]);
            }
            // Partner charges are always paid to the platform (its methods, its GST invoice), never to a reseller.
            $cfg = $quote['purpose'] === 'partner' ? PaymentConfig::platform() : PaymentConfig::for($ws);
            if ($method === 'razorpay') {
                abort_unless($cfg->enabled('razorpay'), 422, __('Razorpay is not enabled.'));
                $p = Billing::create($ws, $request->user(), $quote, 'razorpay');
                $order = Razorpay::createOrder($cfg, (float) $p->total, 'pay_'.$p->id);
                $p->forceFill(['gateway_order_id' => $order['id']])->save();

                return response()->json(['payment_id' => $p->id, 'order_id' => $order['id'], 'amount' => (int) round((float) $p->total * 100), 'key_id' => $cfg->get('razorpay', 'key_id'), 'name' => $cfg->seller['name'] ?? '', 'description' => $p->describe(), 'prefill' => ['email' => $request->user()->email, 'name' => $request->user()->name]]);
            }
            abort_unless($cfg->enabled($method), 422, __('This payment method is not enabled.'));
            $p = Billing::create($ws, $request->user(), $quote, $method);
            $upi = $method === 'upi' ? 'upi://pay?'.http_build_query(['pa' => $cfg->get('upi', 'vpa'), 'pn' => $cfg->get('upi', 'payee') ?: ($cfg->seller['name'] ?? ''), 'am' => number_format((float) $p->total, 2, '.', ''), 'cu' => 'INR', 'tn' => 'Payment '.$p->id], '', '&', PHP_QUERY_RFC3986) : null;
            Audit::log('billing.payment_started', $p, ['method' => $method, 'total' => (string) $p->total]);

            return response()->json(['payment_id' => $p->id, 'total' => (float) $p->total, 'upi_url' => $upi]);
        } catch (BillingException $e) {
            return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason], 422);
        }
    }

    /** A smaller plan (or yearly -> monthly) starts at the next renewal, with no refund. */
    public function downgrade(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('billing', $ws);
        $data = $request->validate(['plan_id' => ['required', 'integer'], 'interval' => ['required', Rule::in(['month', 'year'])]]);
        $plan = Pricing::plans($ws)->firstWhere('id', (int) $data['plan_id']) ?? abort(422, __('This plan is not available.'));
        $change = Proration::change($ws, $plan, $data['interval']);
        abort_unless($change && $change['mode'] === 'downgrade', 422, __('This is not a downgrade.'));
        Billing::scheduleDowngrade($ws, $request->user(), $plan, $data['interval']);

        return back()->with('success', __(':plan starts at your next renewal. You keep your current plan until then.', ['plan' => $plan->name]));
    }

    /** Razorpay Checkout success handler: verify the signature, then approve. */
    public function razorpayReturn(Request $request, CurrentWorkspace $current, int $payment): JsonResponse
    {
        $this->authorize('billing', $current->get());
        $p = Payment::where('method', 'razorpay')->findOrFail($payment);
        $data = $request->validate(['razorpay_payment_id' => ['required', 'string', 'max:64'], 'razorpay_order_id' => ['required', 'string', 'max:64'], 'razorpay_signature' => ['required', 'string', 'max:128']]);

        $cfg = $p->collected_by_reseller ? PaymentConfig::for($current->get()) : PaymentConfig::platform();
        if ($data['razorpay_order_id'] !== $p->gateway_order_id || ! Razorpay::checkoutSignatureOk($cfg, $data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            return response()->json(['message' => __('We could not verify this payment. If money was debited it will be confirmed automatically.')], 422);
        }
        Billing::approve($p, null, $data['razorpay_payment_id']);

        return response()->json(['status' => 'approved']);
    }

    /** UPI UTR / bank reference + screenshot -> review queue. */
    public function submitProof(Request $request, CurrentWorkspace $current, int $payment): RedirectResponse
    {
        $this->authorize('billing', $current->get());
        $p = Payment::whereIn('method', ['upi', 'bank'])->whereIn('status', ['pending', 'rejected'])->findOrFail($payment);
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:64', $p->method === 'upi' ? 'regex:/^[0-9A-Za-z]{10,22}$/' : 'regex:/^[0-9A-Za-z\-\/ ]{4,64}$/'],
            'proof' => [$p->method === 'bank' ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['reference.regex' => $p->method === 'upi' ? __('Enter the 12-digit UTR / UPI reference number.') : __('Enter the bank reference number.')]);

        if (Payment::withoutGlobalScopes()->where('reference', $data['reference'])->where('id', '!=', $p->id)->whereIn('status', ['review', 'approved'])->exists()) {
            throw ValidationException::withMessages(['reference' => __('This reference was already submitted.')]);
        }

        $path = $request->file('proof')?->store('payment-proofs/'.$p->workspace_id, 'local');
        $p->forceFill(['reference' => $data['reference'], 'notes' => $data['notes'] ?? null, 'proof_path' => $path ?? $p->proof_path, 'status' => 'review', 'reject_reason' => null])->save();
        Audit::log('billing.payment_submitted', $p, ['method' => $p->method, 'reference' => $p->reference]);
        PlatformEvents::paymentAttention($p, 'Payment awaiting approval', strtoupper($p->method).' reference '.$p->reference);
        Billing::notify($current->get()->loadMissing('owner'), 'payment_received', ['amount' => Billing::money($p->total), 'method' => strtoupper($p->method), 'reference' => $p->reference, 'workspace' => $current->get()->name]);

        return back()->with('success', __('Thanks! We will confirm your payment shortly.'));
    }

    public function cancel(CurrentWorkspace $current, int $payment): RedirectResponse
    {
        $this->authorize('billing', $current->get());
        $p = Payment::where('status', 'pending')->findOrFail($payment);
        $p->forceFill(['status' => 'failed', 'notes' => 'Cancelled by customer'])->save();

        return back();
    }

    public function profile(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('billing', $ws);
        $data = $request->validate([
            'legal_name' => ['nullable', 'string', 'max:150'],
            'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'state_code' => ['nullable', 'string', 'regex:/^[0-9]{2}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
        ], ['gstin.regex' => __('Enter a valid 15-character GSTIN.')]);
        if (! empty($data['gstin'])) {
            $data['state_code'] = substr($data['gstin'], 0, 2); // GSTIN starts with the state code
        }
        $ws->forceFill(['billing_profile' => array_filter($data, fn ($v) => $v !== null && $v !== '')])->save();
        Audit::log('billing.profile_updated', $ws, []);

        return back()->with('success', __('Billing details saved.'));
    }

    public function invoice(CurrentWorkspace $current, int $invoice): HttpResponse
    {
        $this->authorize('billing', $current->get());
        $i = Invoice::with('payment')->findOrFail($invoice);

        return response(InvoicePdf::render($i), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$i->number.'.pdf"']);
    }

    /** @return array<string, mixed> */
    private function purchase(Request $request): array
    {
        return $request->validate([
            'purpose' => ['required', Rule::in(['plan', 'addon', 'wallet', 'partner'])],
            'charge_ids' => ['nullable', 'array', 'max:200'],
            'charge_ids.*' => ['integer'],
            'plan_id' => ['nullable', 'integer'],
            'interval' => ['nullable', Rule::in(['month', 'year'])],
            'addons' => ['nullable', 'array'],
            'addons.extra_numbers' => ['nullable', 'integer', 'min:0', 'max:50'],
            'addons.extra_messages' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'coupon' => ['nullable', 'string', 'max:32'],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:500000'],
        ]);
    }
}
