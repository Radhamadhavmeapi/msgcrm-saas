<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    use BelongsToWorkspace;

    public const METHODS = ['razorpay', 'upi', 'bank', 'manual', 'wallet'];

    protected $fillable = ['workspace_id', 'reseller_id', 'collected_by_reseller', 'user_id', 'purpose', 'plan_id', 'interval', 'addons', 'coupon_id', 'subtotal', 'discount', 'tax', 'total', 'currency', 'method', 'status', 'reference', 'gateway_order_id', 'proof_path', 'notes', 'reviewed_by', 'reviewed_at', 'reject_reason', 'paid_at', 'meta'];

    protected function casts(): array
    {
        return ['collected_by_reseller' => 'boolean', 'addons' => 'array', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2', 'reviewed_at' => 'datetime', 'paid_at' => 'datetime', 'meta' => 'array'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** The payment's current invoice (a corrected payment gets a new one; the old one is cancelled by a credit note). */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('type', 'invoice')->whereNull('cancelled_at'));
    }

    /** Every invoice and credit note issued for this payment, oldest first. */
    public function documents(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    public function describe(): string
    {
        return match ($this->purpose) {
            'plan' => ($this->plan?->name ?? 'Plan').' ('.($this->interval === 'year' ? 'yearly' : 'monthly').')',
            'wallet' => 'Wallet top-up',
            'partner' => 'Partner programme: '.count((array) ($this->addons['charge_ids'] ?? [])).' charge(s)',
            default => collect($this->addons ?? [])->map(fn ($v, $k) => $k === 'extra_numbers' ? "+{$v} numbers" : '+'.number_format((int) $v).' messages/month')->implode(', '),
        };
    }
}
