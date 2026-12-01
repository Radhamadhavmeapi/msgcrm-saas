<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\Billing\Billing;
use App\Support\Billing\Razorpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /hooks/razorpay: payment.captured / order.paid approve the matching payment (idempotent). */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if (! Razorpay::webhookSignatureOk($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $event = (string) $request->input('event');
        $entity = $request->input('payload.payment.entity', []);
        $orderId = $entity['order_id'] ?? $request->input('payload.order.entity.id');

        if (! in_array($event, ['payment.captured', 'order.paid', 'payment.failed'], true) || ! $orderId) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $p = Payment::withoutGlobalScopes()->where('gateway_order_id', $orderId)->first();
        if (! $p) {
            return response()->json(['ok' => true, 'ignored' => 'unknown_order']);
        }

        if ($event === 'payment.failed') {
            $p->status === 'pending' && $p->forceFill(['status' => 'failed', 'notes' => mb_substr((string) ($entity['error_description'] ?? 'Payment failed'), 0, 500)])->save();

            return response()->json(['ok' => true]);
        }

        // Amount must match what we asked for.
        $paid = (int) ($entity['amount'] ?? $request->input('payload.order.entity.amount_paid', 0));
        if ($paid !== (int) round((float) $p->total * 100)) {
            $p->forceFill(['status' => 'review', 'notes' => 'Amount mismatch from Razorpay: '.$paid])->save();

            return response()->json(['ok' => true, 'review' => true]);
        }

        Billing::approve($p, null, $entity['id'] ?? $p->reference);

        return response()->json(['ok' => true]);
    }
}
