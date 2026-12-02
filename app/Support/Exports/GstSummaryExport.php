<?php

namespace App\Support\Exports;

use App\Models\User;
use App\Support\Permissions\AdminPermissions;

/** GST summary by month for filing: invoices, taxable value, CGST / SGST / IGST, B2B vs B2C. Platform-issued invoices. */
class GstSummaryExport extends Exporter
{
    public function title(): string
    {
        return 'GST summary';
    }

    public function filename(): string
    {
        return 'gst-summary-'.($this->params['from'] ?? 'all').'-to-'.($this->params['to'] ?? 'now');
    }

    public function authorize(User $user): bool
    {
        return AdminPermissions::can($user, 'revenue');
    }

    public function estimate(): int
    {
        return 1;
    }

    public function columns(): array
    {
        return ['month', 'invoices', 'b2b_invoices', 'b2c_invoices', 'taxable_value', 'cgst', 'sgst', 'igst', 'total_tax', 'invoice_total'];
    }

    /** @return list<array<string, float|int|string>> */
    public static function summary(array $params): array
    {
        $by = [];
        foreach (InvoiceRegisterExport::query($params)->orderBy('issued_at')->get(['issued_at', 'subtotal', 'discount', 'cgst', 'sgst', 'igst', 'total', 'buyer']) as $i) {
            $m = $i->issued_at?->format('Y-m') ?? 'unknown';
            $r = $by[$m] ?? ['month' => $m, 'invoices' => 0, 'b2b_invoices' => 0, 'b2c_invoices' => 0, 'taxable_value' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'total_tax' => 0.0, 'invoice_total' => 0.0];
            $r['invoices']++;
            empty($i->buyer['gstin']) ? $r['b2c_invoices']++ : $r['b2b_invoices']++;
            $r['taxable_value'] += (float) $i->subtotal - (float) $i->discount;
            $r['cgst'] += (float) $i->cgst;
            $r['sgst'] += (float) $i->sgst;
            $r['igst'] += (float) $i->igst;
            $r['total_tax'] += (float) $i->cgst + (float) $i->sgst + (float) $i->igst;
            $r['invoice_total'] += (float) $i->total;
            $by[$m] = $r;
        }

        return array_values(array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r), $by));
    }

    public function rows(): iterable
    {
        foreach (self::summary($this->params) as $r) {
            yield array_values($r);
        }
    }
}
