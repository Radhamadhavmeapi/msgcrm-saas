<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Builds Live Chat conversations from messages received before the inbox existed. Insert-only and
 * idempotent (unique number + phone), so it is safe to run on any database.
 */
return new class extends Migration
{
    public function up(): void
    {
        $threads = DB::table('messages')
            ->where('direction', 'in')->whereNotNull('remote_phone')
            ->selectRaw('workspace_id, wa_number_id, remote_phone, max(id) as last_id, count(*) as n')
            ->groupBy('workspace_id', 'wa_number_id', 'remote_phone')
            ->get();

        foreach ($threads->chunk(500) as $chunk) {
            $last = DB::table('messages')->whereIn('id', $chunk->pluck('last_id'))->get()->keyBy('id');
            $rows = [];

            foreach ($chunk as $t) {
                $m = $last[$t->last_id];
                $contact = DB::table('contacts')->where('workspace_id', $t->workspace_id)->where('phone', $t->remote_phone)->whereNull('deleted_at')->value('id');
                $rows[] = [
                    'workspace_id' => $t->workspace_id,
                    'wa_number_id' => $t->wa_number_id,
                    'contact_id' => $contact,
                    'phone' => $t->remote_phone,
                    'name' => $m->remote_name,
                    'status' => 'open',
                    'unread_count' => 0,
                    'last_message_at' => $m->created_at,
                    'last_message_preview' => mb_substr((string) ($m->body ?? '['.$m->type.']'), 0, 200),
                    'last_direction' => 'in',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::table('conversations')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        // Data backfill: nothing to undo structurally.
    }
};
