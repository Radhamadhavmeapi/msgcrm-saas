<?php

namespace App\Support\Groups;

use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\WhatsAppEngine;
use App\Support\Tenancy\CurrentWorkspace;

/** Tells the engine which groups' messages to forward (only groups with moderation or keyword replies on). */
class GroupWatch
{
    /** $force: also send an empty list (a group was just switched off); otherwise nothing to watch = no call. */
    public static function push(WaNumber $number, bool $force = false): void
    {
        if ($number->status !== 'connected') {
            return;
        }
        $jids = WaGroup::where('wa_number_id', $number->id)->get()->filter(fn (WaGroup $g) => $g->watched())->pluck('jid')->values()->all();
        if (! $jids && ! $force) {
            return;
        }
        rescue(fn () => app(WhatsAppEngine::class)->watchGroups($number, $jids), null, false);
    }

    /** Every connected number (scheduled: the engine forgets the list when it restarts). */
    public static function pushAll(): void
    {
        $numbers = WaNumber::withoutGlobalScopes()->where('status', 'connected')
            ->whereIn('id', WaGroup::withoutGlobalScopes()->where(fn ($q) => $q->where('auto_reply', true)->orWhereNotNull('moderation'))->select('wa_number_id'))
            ->get();
        foreach ($numbers as $n) {
            if ($ws = Workspace::find($n->workspace_id)) {
                app(CurrentWorkspace::class)->runAs($ws, fn () => self::push($n));
            }
        }
    }
}
