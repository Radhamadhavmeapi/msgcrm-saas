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
            'scheduled_plan' => 'array',
            'billing_profile' => 'array',
            'addons' => 'array',
            'role_permissions' => 'array',
            'crm_settings' => 'array',
            'business' => 'array',
            'feature_overrides' => 'array',
            'sending_suspended_at' => 'datetime',
            'abuse_reviewed_until' => 'datetime',
            'partner_paid_until' => 'datetime', 'partner_trial_ends_at' => 'datetime', 'partner_auto_renew' => 'boolean',
            'read_only_at' => 'datetime', 'first_paid_at' => 'datetime',
        ];
    }

    public function numbers(): HasMany
    {
        return $this->hasMany(WaNumber::class);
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
        return $this->belongsToMany(User::class, 'workspace_user')->withPivot(['role', 'available', 'working_hours', 'last_assigned_at', 'number_ids', 'branch_id'])->withTimestamps();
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

        // Admin overrides for this workspace only (raise or lower a limit; null = unlimited).
        foreach (($this->feature_overrides['limits'] ?? []) as $key => $value) {
            if (array_key_exists($key, $limits) || in_array($key, self::OVERRIDABLE_LIMITS, true)) {
                $limits[$key] = $value === null ? null : (int) $value;
            }
        }

        return $limits;
    }

    /** Limits an admin can override per workspace (plan columns). */
    public const OVERRIDABLE_LIMITS = ['max_numbers', 'max_messages_month', 'max_contacts', 'max_storage_mb', 'max_agents', 'max_campaigns_month', 'max_flows', 'max_api_calls_month', 'max_ai_tokens_month'];

    /** A plan limit with the workspace override applied (null = unlimited / no plan). */
    public function limit(string $key): ?int
    {
        $o = $this->feature_overrides['limits'] ?? [];
        if (array_key_exists($key, $o)) {
            return $o[$key] === null ? null : (int) $o[$key];
        }
        if (in_array($key, ['max_numbers', 'max_messages_month', 'max_contacts', 'max_storage_mb'], true)) {
            return $this->planLimits()[$key] ?? null;
        }
        $v = $this->plan?->{$key};

        return $v === null ? null : (int) $v;
    }

    /** Plan feature with the admin override (enable or disable for this workspace only). No plan = everything on. */
    public function hasFeature(string $feature): bool
    {
        $o = $this->feature_overrides['features'] ?? [];
        if (array_key_exists($feature, $o)) {
            return (bool) $o[$feature];
        }

        return ! $this->plan || $this->plan->hasFeature($feature);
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
        return $this->sending_suspended_at !== null || $this->read_only_at !== null || $this->billingState() === 'paused' || $this->ownerUntrusted();
    }

    private ?bool $ownerUntrustedMemo = null;

    /** The owner has not verified their email / passed the human check yet, or is suspended: no numbers, sending or API. */
    public function ownerUntrusted(): bool
    {
        return $this->ownerUntrustedMemo ??= ($o = $this->owner) !== null && ! $o->isTrusted();
    }

    /** Read-only (partner's wholesale charge unpaid 7 days after due): everything visible, nothing can change or send. */
    public function isReadOnly(): bool
    {
        return $this->read_only_at !== null;
    }

    /** Why sending is blocked: admin (suspended by the platform) | unverified (owner's account checks) | read_only | plan_expired | null. */
    public function sendingBlock(): ?string
    {
        return match (true) {
            $this->sending_suspended_at !== null => 'admin',
            $this->ownerUntrusted() => 'unverified',
            $this->read_only_at !== null => 'read_only',
            $this->billingState() === 'paused' => 'plan_expired',
            default => null,
        };
    }

    /** The refusal text for a blocked send (engine, direct sends, API). */
    public function sendingBlockMessage(): string
    {
        return match ($this->sendingBlock()) {
            'admin' => 'Sending is suspended for this workspace by the platform. Contact support.',
            'unverified' => 'Verify the account owner\'s email and finish the security check before connecting numbers or sending.',
            'read_only' => 'This account is read-only for now. Please contact your provider.',
            default => 'Sending is paused because the plan expired. Renew to continue.',
        };
    }

    /** Messages sent in the last hour reached the admin throttle. */
    public function throttled(): bool
    {
        return $this->throttle_per_hour !== null
            && Message::withoutGlobalScopes()->where('workspace_id', $this->id)->where('direction', 'out')->where('created_at', '>=', now()->subHour())->count() >= $this->throttle_per_hour;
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
