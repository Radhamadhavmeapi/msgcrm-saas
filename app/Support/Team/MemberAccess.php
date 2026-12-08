<?php

namespace App\Support\Team;

use App\Enums\WorkspaceRole;
use App\Models\Branch;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Crm\CrmSettings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

/**
 * What the signed-in member may see in the current workspace, set once per request (EnsureWorkspace,
 * API auth). Owner / admin / manager: every number, full phone numbers. Agent / viewer: only their numbers
 * (workspace_user.number_ids, narrowed to their branch) and, with "Hide customer numbers from agents"
 * on (default), masked phone numbers. Jobs, the engine callbacks and console commands never set it:
 * there nothing is limited.
 */
class MemberAccess
{
    private ?int $workspaceId = null;

    private ?int $userId = null;

    private ?WorkspaceRole $role = null;

    /** @var list<int>|null null = every number */
    private ?array $numberIds = null;

    private bool $mask = false;

    public function set(Workspace $ws, User $user): void
    {
        $this->reset();
        $row = DB::table('workspace_user')->where('workspace_id', $ws->id)->where('user_id', $user->id)->first();
        if (! $row) {
            return;
        }
        $this->workspaceId = $ws->id;
        $this->userId = $user->id;
        $this->role = WorkspaceRole::tryFrom($row->role);
        [$this->numberIds, $this->mask] = self::compute($ws, $this->role, $row->number_ids, $row->branch_id);
    }

    public function reset(): void
    {
        $this->workspaceId = $this->userId = null;
        $this->role = null;
        $this->numberIds = null;
        $this->mask = false;
    }

    /** @return array{0: list<int>|null, 1: bool} */
    public static function compute(Workspace $ws, ?WorkspaceRole $role, mixed $numberIds, mixed $branchId): array
    {
        if (! $role || $role->fullAccess()) {
            return [null, false];
        }
        $ids = is_string($numberIds) ? json_decode($numberIds, true) : $numberIds;
        $ids = is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : null;
        if ($branchId) {
            $inBranch = WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('branch_id', $branchId)->pluck('id')->map(fn ($i) => (int) $i)->all();
            $ids = $ids === null ? $inBranch : array_values(array_intersect($ids, $inBranch));
        }

        return [$ids, (bool) CrmSettings::get($ws, 'team.mask_numbers')];
    }

    /** Limits apply only while acting in the workspace they were computed for (runAs() into another one lifts them). */
    private function active(): bool
    {
        return $this->workspaceId !== null && app(CurrentWorkspace::class)->id() === $this->workspaceId;
    }

    /** @return list<int>|null null = no limit */
    public function numberIds(): ?array
    {
        return $this->active() ? $this->numberIds : null;
    }

    public function limited(): bool
    {
        return $this->numberIds() !== null;
    }

    public function allows(?int $numberId): bool
    {
        $ids = $this->numberIds();

        return $ids === null || ($numberId !== null && in_array($numberId, $ids, true));
    }

    public function masks(): bool
    {
        return $this->active() && $this->mask;
    }

    public function role(): ?WorkspaceRole
    {
        return $this->active() ? $this->role : null;
    }

    /** Full access = may join the workspace-wide live channel (sees every chat, unmasked). */
    public function full(): bool
    {
        return ! $this->limited() && ! $this->masks();
    }

    /** Validated number / branch choice for a member or an invitation (ids from this workspace only). */
    public static function sanitizeAccess(?array $numberIds, mixed $branchId): array
    {
        $ids = $numberIds === null ? null : WaNumber::whereIn('id', array_map('intval', $numberIds))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
        $branch = $branchId ? Branch::whereKey((int) $branchId)->value('id') : null;

        return ['number_ids' => $ids, 'branch_id' => $branch];
    }

    /** Can this member export contacts / chats / reports? Owner + admin; manager when the workspace allows it. */
    public static function canExport(User $user, Workspace $ws): bool
    {
        return match ($user->roleIn($ws)) {
            WorkspaceRole::Owner, WorkspaceRole::Admin => true,
            WorkspaceRole::Manager => (bool) CrmSettings::get($ws, 'team.manager_export'),
            default => false,
        };
    }

    /** Members (with Live Chat manage rights) who may work chats on a number. @return \Illuminate\Support\Collection<int, User> */
    public static function membersForNumber(Workspace $ws, WaNumber $number)
    {
        return $ws->users()->get()->filter(function (User $u) use ($ws, $number) {
            [$ids] = self::compute($ws, WorkspaceRole::tryFrom($u->pivot->role), $u->pivot->number_ids, $u->pivot->branch_id);

            return $ids === null || in_array($number->id, $ids, true);
        })->values();
    }
}
