<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A partner programme plan (Admin → Partner plans). Money in INR before GST. */
class PartnerPlan extends Model
{
    protected $fillable = ['slug', 'name', 'type', 'fee', 'term_months', 'included_accounts', 'wholesale_starter_year', 'wholesale_premium_year',
        'wholesale_starter_month', 'wholesale_premium_month', 'conditions', 'conditions_summary', 'priority_support', 'android_app_included', 'is_active', 'sort'];

    public const TYPES = ['referral', 'reseller', 'whitelabel'];

    public const SLUGS = ['referral', 'reseller', 'free-whitelabel', 'paid-whitelabel', 'whitelabel-2yr'];

    protected function casts(): array
    {
        return ['fee' => 'decimal:2', 'wholesale_starter_year' => 'decimal:2', 'wholesale_premium_year' => 'decimal:2', 'wholesale_starter_month' => 'decimal:2',
            'wholesale_premium_month' => 'decimal:2', 'conditions' => 'array', 'priority_support' => 'boolean', 'android_app_included' => 'boolean', 'is_active' => 'boolean',
            'term_months' => 'integer', 'included_accounts' => 'integer'];
    }

    /** Fields the website shows (GET /api/public/partner-plans). @return array<string, mixed> */
    public function publicFields(): array
    {
        $n = fn ($v) => $v === null ? null : (float) $v;

        return [
            'slug' => $this->slug, 'name' => $this->name, 'type' => $this->type, 'fee' => (float) $this->fee, 'currency' => 'INR', 'gst_rate' => 18,
            'term_months' => $this->term_months, 'included_accounts' => $this->included_accounts,
            'wholesale' => ['starter_year' => $n($this->wholesale_starter_year), 'premium_year' => $n($this->wholesale_premium_year),
                'starter_month' => $n($this->wholesale_starter_month), 'premium_month' => $n($this->wholesale_premium_month)],
            'priority_support' => $this->priority_support, 'android_app_included' => $this->android_app_included,
            'conditions_summary' => $this->conditions_summary,
        ];
    }
}
