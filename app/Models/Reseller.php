<?php

namespace App\Models;

use Database\Factories\ResellerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $owner_user_id
 * @property string $name
 * @property string $slug
 * @property string $status
 * @property int|null $max_workspaces
 * @property int|null $max_numbers
 * @property int|null $monthly_message_pool
 */
class Reseller extends Model
{
    /** @use HasFactory<ResellerFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'owner_user_id', 'name', 'slug', 'status',
        'max_workspaces', 'max_numbers', 'monthly_message_pool', 'credits', 'payment_settings', 'invoice_profile', 'commission_rate', 'customers_keep_working',
    ];

    protected $hidden = ['payment_settings'];

    protected function casts(): array
    {
        return [
            'payment_settings' => 'encrypted:array',
            'invoice_profile' => 'array',
            'max_workspaces' => 'integer',
            'max_numbers' => 'integer',
            'monthly_message_pool' => 'integer',
            'credits' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'customers_keep_working' => 'boolean',
            'partner_started_at' => 'datetime', 'partner_term_ends_at' => 'datetime', 'activated_at' => 'datetime',
            'agreement_accepted_at' => 'datetime', 'warning_since' => 'datetime', 'no_live_paid_since' => 'datetime', 'domain_sleeping_at' => 'datetime',
            'included_accounts_total' => 'integer', 'included_accounts_used' => 'integer', 'commission_balance' => 'decimal:2', 'conditions_waived' => 'boolean',
        ];
    }

    /** Partner programme (App\Support\Partners). Legacy resellers have no plan until an admin assigns one. */
    public function partnerPlan(): BelongsTo
    {
        return $this->belongsTo(PartnerPlan::class);
    }

    public function pendingPartnerPlan(): BelongsTo
    {
        return $this->belongsTo(PartnerPlan::class, 'pending_partner_plan_id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(PartnerCharge::class);
    }

    public function isPartner(): bool
    {
        return $this->partner_plan_id !== null && $this->partner_status !== 'legacy';
    }

    public function isWhiteLabel(): bool
    {
        return $this->isPartner() && $this->partnerPlan?->type === 'whitelabel';
    }

    /** White-label brand/domain live? Free white-label goes live with its first paid customer. */
    public function brandLive(): bool
    {
        if (! $this->isPartner()) {
            return true; // legacy resellers: unchanged behaviour
        }
        $plan = $this->partnerPlan;

        return ! ($plan?->conditions['activation_on_first_paid'] ?? false) || $this->activated_at !== null || $this->conditions_waived;
    }

    public function domainSleeping(): bool
    {
        return $this->domain_sleeping_at !== null || ! $this->brandLive();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function branding(): HasOne
    {
        return $this->hasOne(ResellerBranding::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(ResellerDomain::class);
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function canAddWorkspace(): bool
    {
        return $this->max_workspaces === null || $this->workspaces()->count() < $this->max_workspaces;
    }
}
