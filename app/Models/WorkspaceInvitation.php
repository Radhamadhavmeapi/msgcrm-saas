<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $email
 * @property WorkspaceRole $role
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 */
class WorkspaceInvitation extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'email', 'role', 'token_hash', 'invited_by', 'expires_at', 'number_ids', 'branch_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'role' => WorkspaceRole::class,
            'number_ids' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    /**
     * Create (or refresh) an invitation in the current workspace; returns [invitation, plain token].
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(string $email, WorkspaceRole $role, User $inviter): array
    {
        $token = Str::random(48);

        $invitation = self::query()->whereNull('accepted_at')->where('email', $email)->first() ?? new self;
        $invitation->fill([
            'email' => $email,
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays(config('msgsaas.invitation_ttl_days')),
        ])->save();

        return [$invitation, $token];
    }

    /**
     * Look up an invitation by its link token. The invitee is not a member yet, so this
     * deliberately reads across workspaces; the token itself is the authorisation.
     */
    public static function findByToken(string $token): ?self
    {
        return self::withoutGlobalScope(WorkspaceScope::class)
            ->with('workspace')
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }
}
