<?php

namespace App\Support\Groups;

use App\Models\GroupDailyStat;
use App\Models\WaGroup;
use Illuminate\Support\Facades\DB;

/** Per-group daily counters (members, joins, leaves, messages seen, moderation) for the analytics chart. */
class GroupStats
{
    /** @param array<string, int> $inc */
    public static function bump(WaGroup $group, array $inc = []): void
    {
        $date = now()->setTimezone($group->number?->workspace?->timezone ?? 'Asia/Kolkata')->toDateString();
        $row = GroupDailyStat::where('wa_group_id', $group->id)->whereDate('date', $date)->first()
            ?? GroupDailyStat::create(['wa_group_id' => $group->id, 'date' => $date, 'size' => $group->size]);
        $updates = ['size' => $group->size];
        foreach ($inc as $col => $n) {
            $updates[$col] = DB::raw("{$col} + ".(int) $n);
        }
        GroupDailyStat::whereKey($row->id)->update($updates);
    }

    /**
     * Last N days with gaps filled (size carries over).
     *
     * @return list<array{date: string, size: int, joins: int, leaves: int, messages: int, moderated: int}>
     */
    public static function series(WaGroup $group, int $days = 30): array
    {
        $tz = $group->number?->workspace?->timezone ?? 'Asia/Kolkata';
        $from = now()->setTimezone($tz)->subDays($days - 1)->startOfDay();
        $rows = GroupDailyStat::where('wa_group_id', $group->id)->where('date', '>=', $from->toDateString())->get()->keyBy(fn ($r) => $r->date->toDateString());
        $size = (int) (GroupDailyStat::where('wa_group_id', $group->id)->where('date', '<', $from->toDateString())->orderByDesc('date')->value('size') ?? 0);
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->addDays($i)->toDateString();
            $r = $rows[$d] ?? null;
            $size = $r ? (int) $r->size : $size;
            $out[] = ['date' => $d, 'size' => $size, 'joins' => (int) ($r->joins ?? 0), 'leaves' => (int) ($r->leaves ?? 0), 'messages' => (int) ($r->messages ?? 0), 'moderated' => (int) ($r->moderated ?? 0)];
        }
        if ($size === 0 && $group->size > 0) {
            // No history yet: show today's size across the range rather than a flat zero.
            $out = array_map(fn ($p) => $p['size'] ? $p : [...$p, 'size' => $group->size], $out);
        }

        return $out;
    }
}
