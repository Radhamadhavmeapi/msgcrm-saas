<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $reseller_id
 * @property int $owner_id
 * @property string $name
 * @property string $status
 * @property string $timezone
 */
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['reseller_id', 'owner_id', 'name', 'timezone', 'status', 'plan_id', 'plan_expires_at'];

    protected function casts(): array
    {
        return [
            'plan_expires_at' => 'datetime',
            'billing_profile' => 'array',
            'addons' => 'array',
            'role_permissions' => 'array',
            'crm_settings' => 'array',
        ];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')->withPivot(['role', 'available', 'working_hours', 'last_assigned_at'])->withTimestamps();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    public function roleOf(User $user): ?WorkspaceRole
    {
        $role = $this->users()->whereKey($user->id)->value('workspace_user.role');

        return $role ? WorkspaceRole::from($role) : null;
    }

    /**
     * Effective plan limits: the workspace plan, or the default plan (admin settings) when it has none.
     *
     * @return array{name: string, max_numbers: int|null, max_messages_month: int|null}
     */
    public function planLimits(): array
    {
        $plan = $this->plan_id ? $this->plan : null;

        $limits = $plan
            ? ['name' => $plan->name, 'max_numbers' => $plan->max_numbers, 'max_messages_month' => $plan->max_messages_month, 'max_contacts' => $plan->max_contacts, 'max_storage_mb' => $plan->max_storage_mb]
            : [
                'name' => config('msgsaas.default_plan.name'),
                'max_numbers' => Settings::get('whatsapp.default_max_numbers'),
                'max_messages_month' => Settings::get('whatsapp.default_max_messages'),
                'max_contacts' => Settings::get('whatsapp.default_max_contacts'),
                'max_storage_mb' => Settings::get('whatsapp.default_max_storage_mb'),
            ];

        // Paid add-ons raise the caps until they expire (null = unlimited stays unlimited).
        $a = $this->addons ?? [];
        if (isset($a['expires_at']) && now()->lt($a['expires_at'])) {
            foreach (['max_numbers' => 'extra_numbers', 'max_messages_month' => 'extra_messages'] as $limit => $extra) {
                if ($limits[$limit] !== null && ! empty($a[$extra])) {
                    $limits[$limit] = (int) $limits[$limit] + (int) $a[$extra];
                }
            }
        }

        return $limits;
    }

    /** active | grace (expired, still sending for the grace days) | paused (sending stopped, data kept) */
    public function billingState(): string
    {
        if (! $this->plan_expires_at || $this->plan_expires_at->isFuture()) {
            return 'active';
        }

        return now()->lt($this->graceEndsAt()) ? 'grace' : 'paused';
    }

    public function graceEndsAt(): ?CarbonInterface
    {
        return $this->plan_expires_at?->copy()->addDays((int) (Settings::get('billing.grace_days') ?? 3));
    }

    public function sendingPaused(): bool
    {
        return $this->billingState() === 'paused';
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    /**
     * Create a workspace with its owner as a member.
     */
    public static function createFor(User $owner, string $name, ?int $resellerId = null): self
    {
        $workspace = self::create([
            'name' => $name,
            'owner_id' => $owner->id,
            'reseller_id' => $resellerId ?? $owner->reseller_id,
            'timezone' => Settings::get('general.timezone') ?: 'Asia/Kolkata',
        ]);

        $workspace->users()->attach($owner->id, ['role' => WorkspaceRole::Owner->value]);

        return $workspace;
    }
}
