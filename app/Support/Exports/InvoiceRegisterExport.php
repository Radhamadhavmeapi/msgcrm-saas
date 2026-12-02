<?php

namespace App\Support\Exports;

use App\Models\Invoice;
use App\Models\User;
use App\Support\Permissions\AdminPermissions;
use Illuminate\Database\Eloquent\Builder;

/** Invoice register for the accountant. Params: from, to (dates), seller = platform|reseller|all. */
class InvoiceRegisterExport extends Exporter
{
    public function title(): string
    {
        return 'Invoice register';
    }

    public function filename(): string
    {
        return 'invoice-register-'.($this->params['from'] ?? 'all').'-to-'.($this->params['to'] ?? 'now');
    }

    public function authorize(User $user): bool
    {
        return AdminPermissions::can($user, 'revenue');
    }

    public static function query(array $params): Builder
    {
        $seller = $params['seller'] ?? 'platform';

        return Invoice::withoutGlobalScopes()
            ->when(! empty($params['from']), fn ($q) => $q->where('issued_at', '>=', $params['from'].' 00:00:00'))
            ->when(! empty($params['to']), fn ($q) => $q->where('issued_at', '<=', $params['to'].' 23:59:59'))
            ->when($seller !== 'all', fn ($q) => $q->whereIn('payment_id', \App\Models\Payment::withoutGlobalScopes()->select('id')->where('collected_by_reseller', $seller === 'reseller')));
    }

    public function estimate(): int
    {
        return self::query($this->params)->count();
    }

    public function columns(): array
    {
        return ['invoice_no', 'date', 'buyer', 'buyer_gstin', 'state_code', 'type', 'taxable_value', 'cgst', 'sgst', 'igst', 'total', 'seller', 'seller_gstin', 'workspace_id', 'payment_id'];
    }

    public function rows(): iterable
    {
        foreach (self::query($this->params)->orderBy('issued_at')->lazyById(500) as $i) {
            $taxable = round((float) $i->subtotal - (float) $i->discount, 2);
            yield [$i->number, $i->issued_at?->toDateString(), $i->buyer['name'] ?? '', $i->buyer['gstin'] ?? '', $i->buyer['state_code'] ?? '', empty($i->buyer['gstin']) ? 'B2C' : 'B2B',
                $taxable, (float) $i->cgst, (float) $i->sgst, (float) $i->igst, (float) $i->total, $i->seller['name'] ?? '', $i->seller['gstin'] ?? '', $i->workspace_id, $i->payment_id];
        }
    }
}
