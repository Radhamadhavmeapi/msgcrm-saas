<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->belongsToWorkspace($workspace);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManage();
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManage();
    }

    public function billing(User $user, Workspace $workspace): bool
    {
        return $user->roleIn($workspace) === WorkspaceRole::Owner;
    }

    /**
     * Whether $user may change the role of / remove $member.
     * Nobody changes the owner; admins manage agents only; nobody manages themselves here.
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
            $actor === WorkspaceRole::Admin => $target === WorkspaceRole::Agent,
            default => false,
        };
    }
}
