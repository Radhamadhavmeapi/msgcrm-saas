<?php

namespace App\Support\Groups;

use App\Jobs\HandleGroupMessage;
use App\Jobs\SendGroupWelcome;
use App\Models\GroupMemberEvent;
use App\Models\WaGroup;
use App\Models\WaNumber;
use Illuminate\Support\Facades\Cache;

/** Engine group events, inside the number's workspace: joins / leaves / admin changes, and watched messages. */
class GroupEvents
{
    public const ACTIONS = ['add' => 'join', 'remove' => 'leave', 'promote' => 'promote', 'demote' => 'demote'];

    /** @param array<string, mixed> $p {group_jid, action, members: [{phone, jid}], by, includes_me} */
    public static function participants(WaNumber $number, array $p): void
    {
        $group = WaGroup::where('wa_number_id', $number->id)->where('jid', (string) ($p['group_jid'] ?? ''))->first();
        $action = self::ACTIONS[$p['action'] ?? ''] ?? null;
        if (! $group || ! $action) {
            return;
        }
        $members = collect($p['members'] ?? [])->filter(fn ($m) => is_array($m) && ! empty($m['jid']))->take(256);

        if (! empty($p['includes_me'])) {
            // Our own number: became / stopped being admin, or left the group.
            match ($action) {
                'promote' => $group->forceFill(['is_admin' => true])->save(),
                'demote' => $group->forceFill(['is_admin' => false])->save(),
                'leave' => $group->delete(),
                default => null,
            };
            if ($action === 'leave') {
                GroupWatch::push($number, force: true);

                return;
            }
            $members = $members->reject(fn ($m) => ($m['phone'] ?? null) === $number->phone);
        }

        foreach ($members as $m) {
            GroupMemberEvent::create(['wa_group_id' => $group->id, 'phone' => $m['phone'] ?? null, 'member_jid' => mb_substr((string) $m['jid'], 0, 64), 'action' => $action, 'by_phone' => $p['by'] ?? null]);
        }

        $n = $members->count();
        if ($action === 'join' || $action === 'leave') {
            $group->forceFill(['size' => max(0, $group->size + ($action === 'join' ? $n : -$n))])->save();
            GroupStats::bump($group, [$action === 'join' ? 'joins' : 'leaves' => $n]);
        }
        if (in_array($action, ['promote', 'demote'], true)) {
            $admins = collect($group->admins ?? []);
            foreach ($members as $m) {
                $keys = array_filter([$m['phone'] ?? null, preg_replace('/:\d+@/', '@', (string) $m['jid'])]);
                $admins = $action === 'promote' ? $admins->merge($keys) : $admins->reject(fn ($a) => in_array($a, $keys, true));
            }
            $group->forceFill(['admins' => $admins->unique()->values()->all()])->save();
        }

        // Welcome: joins within ~20 s are greeted together in one message.
        if ($action === 'join' && $group->welcome_enabled && $n > 0) {
            $key = "group-welcome:{$group->id}";
            Cache::put($key, [...Cache::get($key, []), ...$members->map(fn ($m) => ['phone' => $m['phone'] ?? null, 'jid' => $m['jid']])->all()], 300);
            if (Cache::add($key.':scheduled', 1, 25)) {
                SendGroupWelcome::dispatch($group->id)->delay(now()->addSeconds(20));
            }
        }
    }

    /** @param array<string, mixed> $p {group_jid, wa_message_id, from, participant_jid, push_name, type, body} */
    public static function message(WaNumber $number, array $p): void
    {
        $group = WaGroup::where('wa_number_id', $number->id)->where('jid', (string) ($p['group_jid'] ?? ''))->first();
        if (! $group) {
            return;
        }
        GroupStats::bump($group, ['messages' => 1]);
        if ($group->watched()) {
            HandleGroupMessage::dispatch($group->workspace_id, $group->id, $p);
        }
    }
}
