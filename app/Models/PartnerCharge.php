<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something a partner owes us: partner fee, wholesale (new / renewal / tier change) or an add-on. Amounts before GST. */
class PartnerCharge extends Model
{
    protected $fillable = ['reseller_id', 'workspace_id', 'kind', 'description', 'tier', 'addon', 'period_start', 'period_end', 'list_amount', 'discount_pct',
        'amount', 'used_included', 'status', 'due_at', 'paid_at', 'payment_id', 'meta'];

    protected function casts(): array
    {
        return ['period_start' => 'datetime', 'period_end' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime', 'list_amount' => 'decimal:2',
            'amount' => 'decimal:2', 'discount_pct' => 'integer', 'used_included' => 'boolean', 'meta' => 'array'];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class)->withoutGlobalScopes();
    }
}
