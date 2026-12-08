<?php

namespace App\Support\Team;

use App\Models\Conversation;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Crm\Assignment;
use App\Support\Permissions\WorkspacePermissions;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Auto-assign per number (Numbers → number → Settings → Routing): who gets a new chat.
 *  off         - nobody (the workspace-wide round robin in Live Chat settings still applies, as before)
 *  round_robin - the member who was assigned least recently
 *  least_busy  - the member with the fewest open chats (ties: least recently assigned)
 *  sticky      - the member who had this contact before (any number), else round robin
 * Candidates: members allowed on the number, with Live Chat rights, marked available and inside their working
 * hours. When the number has agents among them, only agents are picked.
 */
class Routing
{
    public const MODES = ['off', 'round_robin', 'least_busy', 'sticky'];

    public static function pick(WaNumber $number, Conversation $c, ?CarbonInterface $at = null): ?User
    {
        $ws = $number->workspace;
        $mode = in_array($number->routing_mode, self::MODES, true) ? $number->routing_mode : 'off';
        if ($mode === 'off') {
            return null;
        }
        $pool = self::candidates($ws, $number, $at);
        if ($pool->isEmpty()) {
            return null;
        }

        if ($mode === 'sticky') {
            $previous = Conversation::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('phone', $c->phone)->whereNotNull('assigned_to')
                ->whereKeyNot($c->id ?? 0)->latest('last_message_at')->value('assigned_to');
            if ($previous && ($u = $pool->firstWhere('id', (int) $previous))) {
                return $u;
            }
        }

        $lastAssigned = fn (User $u) => $u->pivot->last_assigned_at ? Carbon::parse($u->pivot->last_assigned_at)->getTimestamp() : 0;
        if ($mode === 'least_busy') {
            $open = Conversation::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('status', 'open')->whereIn('assigned_to', $pool->pluck('id'))
                ->selectRaw('assigned_to, count(*) c')->groupBy('assigned_to')->pluck('c', 'assigned_to');

            return $pool->sortBy(fn (User $u) => sprintf('%08d-%012d-%010d', (int) ($open[$u->id] ?? 0), $lastAssigned($u), $u->id))->first();
        }

        return $pool->sortBy(fn (User $u) => sprintf('%012d-%010d', $lastAssigned($u), $u->id))->first();
    }

    /** Assign a new / unassigned chat; true when someone got it. */
    public static function assign(WaNumber $number, Conversation $c): bool
    {
        $agent = self::pick($number, $c);
        if (! $agent) {
            return false;
        }
        $c->forceFill(['assigned_to' => $agent->id, 'assigned_at' => now()])->save();
        Assignment::touch($number->workspace, $agent->id);

        return true;
    }

    /** @return Collection<int, User> */
    public static function candidates(Workspace $ws, WaNumber $number, ?CarbonInterface $at = null): Collection
    {
        $now = ($at ?? now())->copy()->setTimezone($ws->timezone ?: 'Asia/Kolkata');
        $pool = MemberAccess::membersForNumber($ws, $number)
            ->filter(fn (User $u) => (bool) ($u->pivot->available ?? true)
                && WorkspacePermissions::can($u, $ws, 'inbox', WorkspacePermissions::MANAGE)
                && Assignment::working(Assignment::hours($u->pivot->working_hours ?? null), $now))
            ->values();
        $agents = $pool->filter(fn (User $u) => $u->pivot->role === 'agent')->values();

        return $agents->isNotEmpty() ? $agents : $pool;
    }
}
