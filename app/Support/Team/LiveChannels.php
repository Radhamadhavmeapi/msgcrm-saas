<?php

namespace App\Support\Team;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Realtime for limited members. The workspace channel ("workspace.{id}") carries every chat with full numbers,
 * so only full-access members may join it. Agents / viewers limited to some numbers or with masked numbers get
 * their own channel ("workspace.{id}.member.{userId}") with only their numbers' chats, masked when the workspace hides numbers.
 */
class LiveChannels
{
    public static function forUser(Workspace $ws, User $user): string
    {
        return self::isFull($ws, $user) ? 'workspace.'.$ws->id : 'workspace.'.$ws->id.'.member.'.$user->id;
    }

    public static function isFull(Workspace $ws, User $user): bool
    {
        $row = DB::table('workspace_user')->where('workspace_id', $ws->id)->where('user_id', $user->id)->first();
        if (! $row) {
            return false;
        }
        [$ids, $mask] = MemberAccess::compute($ws, WorkspaceRole::tryFrom($row->role), $row->number_ids, $row->branch_id);

        return $ids === null && ! $mask;
    }

    /**
     * Personal channels of limited members allowed on a number, and whether their payloads are masked.
     *
     * @return array{channels: list<string>, mask: bool}
     */
    public static function limited(int $workspaceId, int $numberId): array
    {
        $rows = DB::table('workspace_user')->where('workspace_id', $workspaceId)->whereNotIn('role', ['owner', 'admin', 'manager'])->get();
        if ($rows->isEmpty()) {
            return ['channels' => [], 'mask' => false];
        }
        $ws = Workspace::withoutGlobalScopes()->find($workspaceId);
        $channels = [];
        $mask = false;
        foreach ($rows as $r) {
            [$ids, $m] = MemberAccess::compute($ws, WorkspaceRole::tryFrom($r->role), $r->number_ids, $r->branch_id);
            if ($ids === null && ! $m) {
                continue; // full access: already on the workspace channel
            }
            if ($ids === null || in_array($numberId, $ids, true)) {
                $channels[] = 'workspace.'.$workspaceId.'.member.'.$r->user_id;
                $mask = $mask || $m;
            }
        }

        return ['channels' => $channels, 'mask' => $mask];
    }
}
