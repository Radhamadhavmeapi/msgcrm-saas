<?php

namespace App\Support\Billing;

use App\Models\Reseller;
use App\Models\Workspace;
use App\Support\Settings\Settings;

/**
 * Who collects a workspace's payments and with which methods: the reseller (when it has set up at
 * least one method) or the platform. Secrets stay server-side; public() is safe for the browser.
 */
final class PaymentConfig
{
    /** @param array<string, array<string, mixed>> $m */
    private function __construct(public readonly array $m, public readonly ?Reseller $reseller, public readonly array $seller) {}

    public static function for(Workspace $ws): self
    {
        $r = $ws->reseller_id ? Reseller::find($ws->reseller_id) : null;
        $s = $r?->payment_settings ?? [];
        $resellerMethods = self::normalise($s);

        if ($r && collect($resellerMethods)->contains(fn ($x) => $x['enabled'])) {
            $p = $r->invoice_profile ?? [];

            return new self($resellerMethods, $r, [
                'name' => $p['company_name'] ?? ($r->branding?->app_name ?: $r->name), 'gstin' => $p['gstin'] ?? null, 'state_code' => $p['state_code'] ?? null,
                'address' => $p['address'] ?? null, 'email' => $r->branding?->support_email, 'invoice_prefix' => $p['invoice_prefix'] ?? strtoupper(substr($r->slug, 0, 6)).'-', 'gst_rate' => $p['gst_rate'] ?? null,
            ]);
        }

        return self::platform();
    }

    public static function platform(): self
    {
        $g = fn (string $k) => Settings::get($k);

        return new self(self::normalise([
            'razorpay' => ['enabled' => $g('payments.razorpay.enabled'), 'key_id' => $g('payments.razorpay.key_id'), 'key_secret' => $g('payments.razorpay.key_secret'), 'webhook_secret' => $g('payments.razorpay.webhook_secret')],
            'upi' => ['enabled' => $g('payments.upi.enabled'), 'vpa' => $g('payments.upi.vpa'), 'payee' => $g('payments.upi.payee_name') ?: $g('general.platform_name')],
            'bank' => ['enabled' => $g('payments.bank.enabled'), 'account_name' => $g('payments.bank.account_name'), 'account_number' => $g('payments.bank.account_number'), 'ifsc' => $g('payments.bank.ifsc'), 'bank_name' => $g('payments.bank.bank_name'), 'branch' => $g('payments.bank.branch')],
            'manual' => ['enabled' => $g('payments.manual.enabled'), 'instructions' => $g('payments.manual.instructions')],
        ]), null, [
            'name' => $g('billing.company_name') ?: $g('general.platform_name'), 'gstin' => $g('billing.gstin'), 'state_code' => $g('billing.state_code'),
            'address' => $g('billing.address'), 'email' => $g('general.support_email'), 'invoice_prefix' => $g('billing.invoice_prefix') ?: 'INV-', 'gst_rate' => null,
        ]);
    }

    public static function forReseller(Reseller $r): self
    {
        return new self(self::normalise($r->payment_settings ?? []), $r, []);
    }

    /** @return array<string, array<string, mixed>> */
    private static function normalise(array $s): array
    {
        $rz = $s['razorpay'] ?? [];
        $upi = $s['upi'] ?? [];
        $bank = $s['bank'] ?? [];

        return [
            'razorpay' => ['enabled' => ! empty($rz['enabled']) && filled($rz['key_id'] ?? null) && filled($rz['key_secret'] ?? null)] + $rz,
            'upi' => ['enabled' => ! empty($upi['enabled']) && filled($upi['vpa'] ?? null)] + $upi,
            'bank' => ['enabled' => ! empty($bank['enabled']) && filled($bank['ifsc'] ?? null)] + $bank,
            'manual' => ['enabled' => ! empty($s['manual']['enabled'])] + ($s['manual'] ?? []),
        ];
    }

    public function enabled(string $method): bool
    {
        return (bool) ($this->m[$method]['enabled'] ?? false);
    }

    public function get(string $method, string $key): mixed
    {
        return $this->m[$method][$key] ?? null;
    }

    public function byReseller(): bool
    {
        return $this->reseller !== null;
    }

    /** Safe for the browser (no secrets). */
    public function public(): array
    {
        return [
            'razorpay' => $this->enabled('razorpay') ? ['key_id' => $this->get('razorpay', 'key_id')] : null,
            'upi' => $this->enabled('upi') ? ['vpa' => $this->get('upi', 'vpa'), 'payee' => $this->get('upi', 'payee') ?: ($this->seller['name'] ?? '')] : null,
            'bank' => $this->enabled('bank') ? collect($this->m['bank'])->only(['account_name', 'account_number', 'ifsc', 'bank_name', 'branch'])->all() : null,
            'manual' => $this->enabled('manual') ? ['instructions' => $this->get('manual', 'instructions')] : null,
        ];
    }
}
