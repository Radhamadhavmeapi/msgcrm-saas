<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Notifications\Channels\WhatsAppChannel;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $locale
 * @property bool $is_super_admin
 * @property int|null $reseller_id
 * @property int|null $current_workspace_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'locale'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'current_workspace_id'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'suspended_at' => 'datetime',
            'notification_prefs' => 'array',
            'admin_tags' => 'array',
            'changelog_seen_at' => 'datetime',
            'onboarding' => 'array',
            'chat_alerts' => 'array',
            'crm_prefs' => 'array',
            'whatsapp_optin' => 'boolean',
        ];
    }

    /** Notification kinds a user can tune (in-app is always on). */
    public const NOTIFICATION_KINDS = ['number_disconnected', 'campaign_paused', 'campaign_completed', 'payment', 'support', 'plan_expiry', 'security', 'import_finished', 'export_ready'];

    /** Master admin only: the platform's own system alerts (Command centre). */
    public const ADMIN_KINDS = ['admin_system'];

    public const NOTIFICATION_CHANNELS = ['inapp', 'email', 'whatsapp'];

    /** Payment receipts / invoices and security notices always go by e-mail (in-app ones can still be cleared). */
    public const EMAIL_LOCKED = ['payment', 'security'];

    /** Email is on by default, WhatsApp off. */
    /** The user's choice per notice type and channel (inapp / email / whatsapp). Everything is on until they turn it off. */
    public function wantsNotification(string $kind, string $channel): bool
    {
        if ($channel === 'email' && in_array($kind, self::EMAIL_LOCKED, true)) {
            return true;
        }
        $saved = $this->notification_prefs[$kind][$channel] ?? null;
        if ($saved !== null) {
            return (bool) $saved;
        }

        // Frequent personal notices (tasks, exports, automation): in-app only until turned on.
        return $channel === 'inapp' || ! in_array($kind, ['task', 'export_ready', 'automation'], true);
    }

    /**
     * Channels for a notification of this kind, by the user's choice.
     *
     * @return list<string|class-string>
     */
    public function notificationChannels(string $kind): array
    {
        return array_values(array_filter([
            $this->wantsNotification($kind, 'inapp') ? 'database' : null,
            $this->email && $this->wantsNotification($kind, 'email') ? 'mail' : null,
            $this->phone && $this->wantsNotification($kind, 'whatsapp') ? WhatsAppChannel::class : null,
        ]));
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')->withPivot('role')->withTimestamps();
    }

    public function ownedWorkspaces(): HasMany
    {
        return $this->hasMany(Workspace::class, 'owner_id');
    }

    public function currentWorkspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'current_workspace_id');
    }

    public function belongsToWorkspace(Workspace $workspace): bool
    {
        return $this->workspaces()->whereKey($workspace->id)->exists();
    }

    public function roleIn(Workspace $workspace): ?WorkspaceRole
    {
        return $workspace->roleOf($this);
    }

    /** Platform sub-admin role (null for everyone else; super admins need none). */
    public function adminRole(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class);
    }

    /** Super admin or sub-admin: may open the admin panel (modules still checked per permission). */
    public function isPlatformAdmin(): bool
    {
        return $this->is_super_admin || $this->admin_role_id !== null;
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /** The reseller account this user runs (reseller panel access). */
    public function ownedReseller(): HasOne
    {
        return $this->hasOne(Reseller::class, 'owner_user_id');
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function switchWorkspace(Workspace $workspace): void
    {
        $this->forceFill(['current_workspace_id' => $workspace->id])->save();
    }
}
