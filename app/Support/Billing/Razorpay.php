<?php

namespace App\Support\Billing;

use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Http;

/** Razorpay Orders API + signature checks (checkout and webhook). */
class Razorpay
{
    public static function enabled(): bool
    {
        return (bool) Settings::get('payments.razorpay.enabled') && filled(Settings::get('payments.razorpay.key_id')) && filled(Settings::get('payments.razorpay.key_secret'));
    }

    /** @return array{id: string} */
    public static function createOrder(float $amount, string $receipt): array
    {
        $r = Http::withBasicAuth((string) Settings::get('payments.razorpay.key_id'), (string) Settings::get('payments.razorpay.key_secret'))
            ->timeout(15)->acceptJson()
            ->post('https://api.razorpay.com/v1/orders', ['amount' => (int) round($amount * 100), 'currency' => 'INR', 'receipt' => $receipt]);

        if (! $r->successful() || ! $r->json('id')) {
            throw new BillingException('gateway_error', __('Razorpay is not available right now. Try UPI or bank transfer.'));
        }

        return ['id' => (string) $r->json('id')];
    }

    public static function checkoutSignatureOk(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, (string) Settings::get('payments.razorpay.key_secret')), $signature);
    }

    public static function webhookSignatureOk(string $body, string $signature): bool
    {
        $secret = (string) Settings::get('payments.razorpay.webhook_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }
}
