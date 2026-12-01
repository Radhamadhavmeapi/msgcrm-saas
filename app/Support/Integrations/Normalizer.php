<?php

namespace App\Support\Integrations;

use Illuminate\Http\Request;

/**
 * Turns store webhooks into one shape:
 * ['event' => order_created|order_shipped|order_cancelled|abandoned_cart|incoming|new_row|null,
 *  'phone' => raw, 'name' => ..., 'email' => ..., 'ref' => order/checkout id, 'vars' => [...]]
 */
class Normalizer
{
    public static function woocommerce(Request $r): array
    {
        $topic = (string) $r->header('X-WC-Webhook-Topic');
        $o = $r->json()->all();
        $status = (string) ($o['status'] ?? '');
        $event = match (true) {
            $topic === 'order.created' => 'order_created',
            $topic === 'order.updated' && $status === 'completed' => 'order_shipped',
            $topic === 'order.updated' && in_array($status, ['cancelled', 'refunded', 'failed'], true) => 'order_cancelled',
            default => null,
        };
        $b = $o['billing'] ?? [];

        return [
            'event' => $event,
            'phone' => (string) ($b['phone'] ?? ''),
            'name' => trim(($b['first_name'] ?? '').' '.($b['last_name'] ?? '')),
            'email' => $b['email'] ?? null,
            'ref' => (string) ($o['id'] ?? ''),
            'vars' => [
                'order_id' => (string) ($o['number'] ?? $o['id'] ?? ''),
                'order_total' => trim(($o['currency_symbol'] ?? $o['currency'] ?? '').' '.($o['total'] ?? '')),
                'order_status' => $status,
                'items' => collect($o['line_items'] ?? [])->map(fn ($i) => ($i['quantity'] ?? 1).' × '.($i['name'] ?? ''))->implode(', '),
                'customer_name' => trim(($b['first_name'] ?? '').' '.($b['last_name'] ?? '')),
                'tracking_url' => (string) (collect($o['meta_data'] ?? [])->firstWhere('key', '_tracking_url')['value'] ?? ''),
            ],
        ];
    }

    public static function shopify(Request $r): array
    {
        $topic = (string) $r->header('X-Shopify-Topic');
        $o = $r->json()->all();
        $customer = $o['customer'] ?? [];
        $address = $o['shipping_address'] ?? $o['billing_address'] ?? [];
        $event = match ($topic) {
            'orders/create' => 'order_created',
            'orders/fulfilled' => 'order_shipped',
            'orders/cancelled' => 'order_cancelled',
            'checkouts/create', 'checkouts/update' => 'abandoned_cart',
            default => null,
        };
        $name = trim(($customer['first_name'] ?? $address['first_name'] ?? '').' '.($customer['last_name'] ?? $address['last_name'] ?? ''));

        return [
            'event' => $event,
            'phone' => (string) ($o['phone'] ?? $customer['phone'] ?? $address['phone'] ?? ''),
            'name' => $name,
            'email' => $o['email'] ?? $customer['email'] ?? null,
            'ref' => (string) ($o['token'] ?? $o['id'] ?? ''),
            'vars' => [
                'order_id' => (string) ($o['name'] ?? $o['order_number'] ?? $o['id'] ?? ''),
                'order_total' => trim(($o['currency'] ?? '').' '.($o['total_price'] ?? '')),
                'order_status' => (string) ($o['financial_status'] ?? ''),
                'items' => collect($o['line_items'] ?? [])->map(fn ($i) => ($i['quantity'] ?? 1).' × '.($i['title'] ?? ''))->implode(', '),
                'customer_name' => $name,
                'tracking_url' => (string) ($o['fulfillments'][0]['tracking_url'] ?? ''),
                'checkout_url' => (string) ($o['abandoned_checkout_url'] ?? ''),
            ],
        ];
    }

    /** Zapier / Make / Pabbly / Google Sheets: {phone, name?, email?, tags?, template_id?, text?, vars?} */
    public static function generic(Request $r, string $event): array
    {
        $d = $r->json()->all() ?: $r->all();

        return [
            'event' => $event,
            'phone' => (string) ($d['phone'] ?? $d['Phone'] ?? $d['mobile'] ?? ''),
            'name' => $d['name'] ?? $d['Name'] ?? null,
            'email' => $d['email'] ?? $d['Email'] ?? null,
            'ref' => (string) ($d['id'] ?? ''),
            'tags' => array_slice(array_filter((array) ($d['tags'] ?? [])), 0, 10),
            'template_id' => isset($d['template_id']) ? (int) $d['template_id'] : null,
            'text' => isset($d['text']) ? (string) $d['text'] : null,
            'vars' => collect((array) ($d['vars'] ?? $d))->filter(fn ($v) => is_scalar($v))->map(fn ($v) => mb_substr((string) $v, 0, 500))->take(30)->all(),
        ];
    }
}
