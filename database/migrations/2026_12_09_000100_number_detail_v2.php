<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Number detail v2: connection events (timeline + uptime), per-number "pause sending", the
 * WhatsApp profile as last read from the engine, and when the number was first linked.
 * Additive only; existing connect/disconnect audit entries are copied into the event table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_number_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            // connected | reconnecting | disconnected | logged_out | paused | resumed
            $table->string('type', 20);
            $table->string('reason', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['wa_number_id', 'created_at']);
        });

        Schema::table('wa_numbers', function (Blueprint $table) {
            $table->timestamp('first_linked_at')->nullable()->after('connected_at');
            $table->timestamp('sending_paused_at')->nullable()->after('daily_cap');
            $table->json('wa_profile')->nullable()->after('avatar_path'); // name, about, business, category, fetched_at
        });

        $map = ['number.connected' => 'connected', 'number.disconnected' => 'disconnected', 'number.logged_out' => 'logged_out'];
        DB::table('audit_logs')->where('subject_type', 'WaNumber')->whereIn('action', array_keys($map))->orderBy('id')
            ->chunkById(1000, function ($rows) use ($map) {
                $numbers = DB::table('wa_numbers')->whereIn('id', $rows->pluck('subject_id'))->pluck('workspace_id', 'id');
                $insert = [];
                foreach ($rows as $r) {
                    if (! isset($numbers[$r->subject_id])) {
                        continue;
                    }
                    $meta = json_decode((string) $r->metadata, true) ?: [];
                    $insert[] = [
                        'workspace_id' => $numbers[$r->subject_id],
                        'wa_number_id' => $r->subject_id,
                        'type' => $map[$r->action],
                        'reason' => isset($meta['reason']) ? mb_substr((string) $meta['reason'], 0, 100) : null,
                        'created_at' => $r->created_at,
                    ];
                }
                if ($insert) {
                    DB::table('wa_number_events')->insert($insert);
                }
            });

        // First link: earliest recorded connect, else the current session start.
        $firsts = DB::table('wa_number_events')->where('type', 'connected')->selectRaw('wa_number_id, min(created_at) as at')->groupBy('wa_number_id')->pluck('at', 'wa_number_id');
        foreach (DB::table('wa_numbers')->get(['id', 'connected_at']) as $n) {
            $at = $firsts[$n->id] ?? $n->connected_at;
            if ($at) {
                DB::table('wa_numbers')->where('id', $n->id)->update(['first_linked_at' => $at]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('wa_numbers', function (Blueprint $table) {
            $table->dropColumn(['first_linked_at', 'sending_paused_at', 'wa_profile']);
        });
        Schema::dropIfExists('wa_number_events');
    }
};
