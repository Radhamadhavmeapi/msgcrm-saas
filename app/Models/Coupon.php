<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['reseller_id', 'code', 'type', 'value', 'plan_ids', 'max_uses', 'used', 'valid_until', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'plan_ids' => 'array', 'valid_until' => 'datetime', 'is_active' => 'boolean', 'max_uses' => 'integer', 'used' => 'integer'];
    }

    /** Null when usable for this plan, otherwise a reason. */
    public function problem(?int $planId): ?string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->valid_until && $this->valid_until->isPast() => 'expired',
            $this->max_uses !== null && $this->used >= $this->max_uses => 'used_up',
            ! empty($this->plan_ids) && ! in_array($planId, $this->plan_ids, true) => 'not_for_plan',
            default => null,
        };
    }

    public function discountOn(float $amount): float
    {
        $d = $this->type === 'percent' ? $amount * min(100, (float) $this->value) / 100 : (float) $this->value;

        return round(min($amount, max(0, $d)), 2);
    }
}
