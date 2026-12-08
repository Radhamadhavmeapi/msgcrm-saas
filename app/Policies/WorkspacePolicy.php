<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Permissions\WorkspacePermissions;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->belongsToWorkspace($workspace);
    }

    /** Change workspace data and settings: owner, admin and manager (members, roles and billing have their own checks). */
    public function update(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->fullAccess();
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManage();
    }

    /** Pay, top up, change plan: owners by default; the owner may grant billing "manage" to other roles. */
    public function billing(User $user, Workspace $workspace): bool
    {
        return WorkspacePermissions::can($user, $workspace, 'billing', WorkspacePermissions::MANAGE);
    }

    /**
     * Whether $user may change the role of / remove $member.
     * Nobody changes the owner; admins manage managers, agents and viewers only; nobody manages themselves here.
     */
    public function manageMember(User $user, Workspace $workspace, User $member): bool
    {
        if ($user->is($member)) {
            return false;
        }

        $actor = $user->roleIn($workspace);
        $target = $member->roleIn($workspace);

        return match (true) {
            $target === null, $target === WorkspaceRole::Owner => false,
            $actor === WorkspaceRole::Owner => true,
            $actor === WorkspaceRole::Admin => in_array($target, [WorkspaceRole::Manager, WorkspaceRole::Agent, WorkspaceRole::Viewer], true),
            default => false,
        };
    }
}
