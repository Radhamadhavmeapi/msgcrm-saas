<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Billing\Billing;
use App\Support\Billing\BillingException;
use App\Support\Billing\InvoicePdf;
use App\Support\Billing\PaymentConfig;
use App\Support\Billing\Pricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reseller payments: own payment methods (secrets encrypted), review queue for payments it collects, invoices. */
class PaymentController extends Controller
{
    public function index(Request $request, Reseller $reseller): Response
    {
        $status = $request->string('status')->toString() ?: 'review';
        $page = Payment::withoutGlobalScopes()->with('plan:id,name', 'invoice:id,payment_id,number')
            ->where('reseller_id', $reseller->id)->where('collected_by_reseller', true)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();
        $names = Workspace::whereIn('id', collect($page->items())->pluck('workspace_id'))->pluck('name', 'id');
        $s = $reseller->payment_settings ?? [];

        return Inertia::render('reseller/payments', [
            'payments' => $page->through(fn (Payment $p) => [
                ...$p->only(['id', 'workspace_id', 'total', 'method', 'status', 'reference', 'notes', 'reject_reason', 'created_at']),
                'workspace' => $names[$p->workspace_id] ?? '#'.$p->workspace_id, 'label' => $p->describe(), 'has_proof' => (bool) $p->proof_path, 'invoice' => $p->invoice?->only(['id', 'number']),
            ]),
            'filters' => ['status' => $status],
            'counts' => Payment::withoutGlobalScopes()->where('reseller_id', $reseller->id)->where('collected_by_reseller', true)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            // Secrets are never sent back; the form shows whether one is set.
            'settings' => [
                'razorpay' => ['enabled' => (bool) ($s['razorpay']['enabled'] ?? false), 'key_id' => $s['razorpay']['key_id'] ?? '', 'has_secret' => filled($s['razorpay']['key_secret'] ?? null), 'has_webhook_secret' => filled($s['razorpay']['webhook_secret'] ?? null)],
                'upi' => ['enabled' => (bool) ($s['upi']['enabled'] ?? false), 'vpa' => $s['upi']['vpa'] ?? '', 'payee' => $s['upi']['payee'] ?? ''],
                'bank' => ['enabled' => (bool) ($s['bank']['enabled'] ?? false)] + collect($s['bank'] ?? [])->only(['account_name', 'account_number', 'ifsc', 'bank_name', 'branch'])->all(),
                'manual' => ['enabled' => (bool) ($s['manual']['enabled'] ?? false), 'instructions' => $s['manual']['instructions'] ?? ''],
            ],
            'invoiceProfile' => $reseller->invoice_profile ?? (object) [],
            'webhookUrl' => route('hooks.razorpay', ['reseller' => $reseller->slug]),
            'collecting' => PaymentConfig::forReseller($reseller)->public() !== ['razorpay' => null, 'upi' => null, 'bank' => null, 'manual' => null],
            'plans' => Plan::where('reseller_id', $reseller->id)->get(['id', 'name']),
            'workspaces' => $reseller->workspaces()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function settings(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate([
            'razorpay.enabled' => ['boolean'], 'razorpay.key_id' => ['nullable', 'string', 'max:64'], 'razorpay.key_secret' => ['nullable', 'string', 'max:128'], 'razorpay.webhook_secret' => ['nullable', 'string', 'max:128'],
            'upi.enabled' => ['boolean'], 'upi.vpa' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z]{2,64}$/'], 'upi.payee' => ['nullable', 'string', 'max:100'],
            'bank.enabled' => ['boolean'], 'bank.account_name' => ['nullable', 'string', 'max:150'], 'bank.account_number' => ['nullable', 'string', 'max:34', 'regex:/^[0-9A-Za-z]+$/'], 'bank.ifsc' => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'], 'bank.bank_name' => ['nullable', 'string', 'max:100'], 'bank.branch' => ['nullable', 'string', 'max:100'],
            'manual.enabled' => ['boolean'], 'manual.instructions' => ['nullable', 'string', 'max:2000'],
            'invoice.company_name' => ['nullable', 'string', 'max:150'], 'invoice.gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'], 'invoice.state_code' => ['nullable', 'string', 'regex:/^[0-9]{2}$/'],
            'invoice.address' => ['nullable', 'string', 'max:500'], 'invoice.invoice_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9\-\/]+$/'],
        ]);
        $old = $reseller->payment_settings ?? [];
        $keep = fn (string $m, string $k) => filled($data[$m][$k] ?? null) ? $data[$m][$k] : ($old[$m][$k] ?? null); // empty secret field = keep
        $reseller->forceFill([
            'payment_settings' => [
                'razorpay' => ['enabled' => (bool) ($data['razorpay']['enabled'] ?? false), 'key_id' => $data['razorpay']['key_id'] ?? null, 'key_secret' => $keep('razorpay', 'key_secret'), 'webhook_secret' => $keep('razorpay', 'webhook_secret')],
                'upi' => ['enabled' => (bool) ($data['upi']['enabled'] ?? false), 'vpa' => $data['upi']['vpa'] ?? null, 'payee' => $data['upi']['payee'] ?? null],
                'bank' => ['enabled' => (bool) ($data['bank']['enabled'] ?? false)] + collect($data['bank'] ?? [])->except('enabled')->all(),
                'manual' => ['enabled' => (bool) ($data['manual']['enabled'] ?? false), 'instructions' => $data['manual']['instructions'] ?? null],
            ],
            'invoice_profile' => $request->has('invoice') ? array_filter($data['invoice'] ?? [], fn ($v) => filled($v)) : $reseller->invoice_profile,
        ])->save();
        Audit::log('reseller.payment_settings_updated', $reseller, ['methods' => collect($reseller->payment_settings)->filter(fn ($m) => $m['enabled'] ?? false)->keys()->all()], resellerId: $reseller->id);
        $this->toast(__('Payment settings saved.'));

        return back();
    }

    public function approve(Request $request, Reseller $reseller, int $payment): RedirectResponse
    {
        Billing::approve($this->own($reseller, $payment, ['pending', 'review']), $request->user());
        $this->toast(__('Payment approved and applied.'));

        return back();
    }

    public function reject(Request $request, Reseller $reseller, int $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        Billing::reject($this->own($reseller, $payment, ['pending', 'review']), $request->user(), $data['reason']);
        $this->toast(__('Payment rejected. The customer was told why.'));

        return back();
    }

    public function proof(Reseller $reseller, int $payment): StreamedResponse
    {
        $p = $this->own($reseller, $payment);
        abort_unless($p->proof_path && Storage::disk('local')->exists($p->proof_path), 404);

        return Storage::disk('local')->response($p->proof_path, null, ['Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'", 'X-Content-Type-Options' => 'nosniff']);
    }

    public function invoice(Reseller $reseller, int $invoice): HttpResponse
    {
        $i = Invoice::withoutGlobalScopes()->where('reseller_id', $reseller->id)->whereHas('payment', fn ($q) => $q->withoutGlobalScopes()->where('collected_by_reseller', true))->findOrFail($invoice);

        return response(InvoicePdf::render($i), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$i->number.'.pdf"']);
    }

    /** Offline payment from one of the reseller's customers. */
    public function manual(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'], 'purpose' => ['required', Rule::in(['plan', 'wallet'])], 'plan_id' => ['required_if:purpose,plan', 'nullable', 'integer'],
            'interval' => ['nullable', Rule::in(['month', 'year'])], 'amount' => ['required_if:purpose,wallet', 'nullable', 'numeric', 'min:1'], 'reference' => ['required', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $ws = $reseller->workspaces()->findOrFail($data['workspace_id']);
        try {
            $quote = Pricing::quote($ws, $data);
        } catch (BillingException $e) {
            throw ValidationException::withMessages(['plan_id' => $e->getMessage()]);
        }
        $p = Billing::create($ws, null, $quote, 'manual', ['reference' => $data['reference'], 'notes' => $data['notes'] ?? null, 'collected_by_reseller' => true]);
        Billing::approve($p, $request->user());
        $this->toast(__('Manual payment recorded and applied.'));

        return back();
    }

    private function own(Reseller $reseller, int $id, ?array $statuses = null): Payment
    {
        return Payment::withoutGlobalScopes()->where('reseller_id', $reseller->id)->where('collected_by_reseller', true)
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))->findOrFail($id);
    }
}
