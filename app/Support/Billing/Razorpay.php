<?php

namespace App\Support\Billing;

use Illuminate\Support\Facades\Http;

/** Razorpay Orders API + signature checks, with the platform's or a reseller's keys. */
class Razorpay
{
    public static function enabled(?PaymentConfig $c = null): bool
    {
        return ($c ?? PaymentConfig::platform())->enabled('razorpay');
    }

    /** @return array{id: string} */
    public static function createOrder(PaymentConfig $c, float $amount, string $receipt): array
    {
        $r = Http::withBasicAuth((string) $c->get('razorpay', 'key_id'), (string) $c->get('razorpay', 'key_secret'))
            ->timeout(15)->acceptJson()
            ->post('https://api.razorpay.com/v1/orders', ['amount' => (int) round($amount * 100), 'currency' => 'INR', 'receipt' => $receipt]);

        if (! $r->successful() || ! $r->json('id')) {
            throw new BillingException('gateway_error', __('Razorpay is not available right now. Try UPI or bank transfer.'));
        }

        return ['id' => (string) $r->json('id')];
    }

    public static function checkoutSignatureOk(PaymentConfig $c, string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, (string) $c->get('razorpay', 'key_secret')), $signature);
    }

    public static function webhookSignatureOk(PaymentConfig $c, string $body, string $signature): bool
    {
        $secret = (string) $c->get('razorpay', 'webhook_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }
}
