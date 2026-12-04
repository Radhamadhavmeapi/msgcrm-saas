<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['reseller_id', 'code', 'type', 'value', 'plan_ids', 'max_uses', 'used', 'once_per_workspace', 'new_customers_only', 'valid_until', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'plan_ids' => 'array', 'valid_until' => 'datetime', 'is_active' => 'boolean', 'max_uses' => 'integer', 'used' => 'integer',
            'once_per_workspace' => 'boolean', 'new_customers_only' => 'boolean'];
    }

    /**
     * Null when usable for this plan (and workspace), otherwise a reason. With a workspace it also checks
     * "one use per workspace" (an approved payment, or one whose proof is under review, used it; an abandoned
     * checkout does not count) and "new customers only" (no approved paid payment yet).
     */
    public function problem(?int $planId, ?Workspace $ws = null): ?string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->valid_until && $this->valid_until->isPast() => 'expired',
            $this->max_uses !== null && $this->used >= $this->max_uses => 'used_up',
            ! empty($this->plan_ids) && ! in_array($planId, $this->plan_ids, true) => 'not_for_plan',
            $ws && $this->once_per_workspace && $this->usedBy($ws) => 'already_used',
            $ws && $this->new_customers_only && self::hasPaid($ws) => 'not_new_customer',
            default => null,
        };
    }

    public function usedBy(Workspace $ws): bool
    {
        return Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('coupon_id', $this->id)->whereIn('status', ['approved', 'review'])->exists();
    }

    /** Has this workspace ever had an approved, paid payment (plan or add-on)? */
    public static function hasPaid(Workspace $ws): bool
    {
        return Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('status', 'approved')->whereIn('purpose', ['plan', 'addon'])->where('total', '>', 0)->exists();
    }

    public function discountOn(float $amount): float
    {
        $d = $this->type === 'percent' ? $amount * min(100, (float) $this->value) / 100 : (float) $this->value;

        return round(min($amount, max(0, $d)), 2);
    }
}
