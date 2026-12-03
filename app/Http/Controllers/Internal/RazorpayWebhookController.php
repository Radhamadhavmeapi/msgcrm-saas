<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Reseller;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Billing\Billing;
use App\Support\Billing\PaymentConfig;
use App\Support\Billing\Razorpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /hooks/razorpay: payment.captured / order.paid approve the matching payment (idempotent). */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, ?string $reseller = null): JsonResponse
    {
        $r = $reseller ? Reseller::where('slug', $reseller)->first() : null;
        if ($reseller && ! $r) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $cfg = $r ? PaymentConfig::forReseller($r) : PaymentConfig::platform();

        if (! Razorpay::webhookSignatureOk($cfg, $request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $event = (string) $request->input('event');
        $entity = $request->input('payload.payment.entity', []);
        $orderId = $entity['order_id'] ?? $request->input('payload.order.entity.id');

        if (! in_array($event, ['payment.captured', 'order.paid', 'payment.failed'], true) || ! $orderId) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        // Each collector's webhook can only settle its own orders.
        $p = Payment::withoutGlobalScopes()->where('gateway_order_id', $orderId)
            ->when($r, fn ($q) => $q->where('collected_by_reseller', true)->where('reseller_id', $r->id), fn ($q) => $q->where('collected_by_reseller', false))->first();
        if (! $p) {
            return response()->json(['ok' => true, 'ignored' => 'unknown_order']);
        }

        if ($event === 'payment.failed') {
            if ($p->status === 'pending') {
                $p->forceFill(['status' => 'failed', 'notes' => mb_substr((string) ($entity['error_description'] ?? 'Payment failed'), 0, 500)])->save();
                PlatformEvents::paymentAttention($p, 'Payment failed', (string) ($entity['error_description'] ?? ''));
            }

            return response()->json(['ok' => true]);
        }

        // Amount must match what we asked for.
        $paid = (int) ($entity['amount'] ?? $request->input('payload.order.entity.amount_paid', 0));
        if ($paid !== (int) round((float) $p->total * 100)) {
            $p->forceFill(['status' => 'review', 'notes' => 'Amount mismatch from Razorpay: '.$paid])->save();
            PlatformEvents::paymentAttention($p, 'Payment needs review', 'Razorpay amount mismatch: '.$paid.' paise');

            return response()->json(['ok' => true, 'review' => true]);
        }

        Billing::approve($p, null, $entity['id'] ?? $p->reference);

        return response()->json(['ok' => true]);
    }
}
