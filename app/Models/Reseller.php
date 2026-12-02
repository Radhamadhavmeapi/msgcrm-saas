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
        ];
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
