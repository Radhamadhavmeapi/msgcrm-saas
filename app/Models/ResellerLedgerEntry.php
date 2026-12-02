<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reseller money ledger: commissions earned on customer payments, credits, debits and payouts. */
class ResellerLedgerEntry extends Model
{
    protected $table = 'reseller_ledger';

    protected $fillable = ['reseller_id', 'type', 'amount', 'balance_after', 'description', 'payment_id', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Records an entry and returns it; amount is signed (+ credit / commission, - debit / payout). */
    public static function record(Reseller $reseller, string $type, float $amount, string $description, ?int $paymentId = null, ?int $by = null): self
    {
        $last = (float) (self::where('reseller_id', $reseller->id)->latest('id')->value('balance_after') ?? 0);

        return self::create(['reseller_id' => $reseller->id, 'type' => $type, 'amount' => round($amount, 2), 'balance_after' => round($last + $amount, 2), 'description' => $description, 'payment_id' => $paymentId, 'created_by' => $by]);
    }
}
