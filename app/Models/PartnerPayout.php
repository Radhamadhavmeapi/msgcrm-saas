<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A partner's commission payout request; paid manually by the platform admin (UPI / bank) with a reference. */
class PartnerPayout extends Model
{
    protected $fillable = ['reseller_id', 'amount', 'method', 'details', 'status', 'reference', 'note', 'requested_by', 'processed_by', 'processed_at'];

    protected $hidden = ['details'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'details' => 'encrypted', 'processed_at' => 'datetime'];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }
}
