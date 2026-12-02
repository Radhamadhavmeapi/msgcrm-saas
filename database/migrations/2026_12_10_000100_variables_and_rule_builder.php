<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Variables helper + automation rule builder.
 *
 * - workspaces.business: business details used by {{business_*}} variables.
 * - keyword_rules: WHEN (trigger) -> IF (conditions) -> THEN (steps, several actions), with a per-day
 *   fired counter. Existing rules are converted to steps here; the legacy columns stay untouched,
 *   so the running code keeps working until the new code is live.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $t) {
            $t->json('business')->nullable();
        });

        Schema::table('keyword_rules', function (Blueprint $t) {
            $t->string('trigger', 20)->default('keyword');  // keyword | any_message | first_message | resolved
            $t->json('conditions')->nullable();             // [{type, ...}]
            $t->json('steps')->nullable();                  // [{type, ...}]
            $t->json('daily_hits')->nullable();             // {"2026-12-10": 3, ...} last 8 days
        });

        // Drip steps can be a written message instead of a template.
        Schema::table('campaign_steps', function (Blueprint $t) {
            $t->text('text')->nullable();
        });

        DB::table('keyword_rules')->whereNull('steps')->orderBy('id')->each(function ($r) {
            $a = json_decode((string) $r->actions, true) ?: [];
            $steps = [];
            if (($a['opt'] ?? null) === 'out') {
                $steps[] = ['type' => 'opt_out'];
            } elseif ($r->reply_type === 'text' && filled($r->reply_text)) {
                $steps[] = ['type' => 'reply_text', 'text' => $r->reply_text];
            } elseif ($r->reply_type === 'template' && $r->template_id) {
                $steps[] = ['type' => 'reply_template', 'template_id' => (int) $r->template_id];
            }
            if (! empty($a['tag_ids'])) {
                $steps[] = ['type' => 'add_tag', 'tag_ids' => array_map('intval', (array) $a['tag_ids'])];
            }
            if (! empty($a['stage_id'])) {
                $steps[] = ['type' => 'move_stage', 'stage_id' => (int) $a['stage_id']];
            }
            if (! empty($a['assign_to'])) {
                $steps[] = ['type' => 'assign_agent', 'user_id' => (int) $a['assign_to']];
            }
            if (($a['opt'] ?? null) === 'in') {
                $steps[] = ['type' => 'opt_in'];
            }

            DB::table('keyword_rules')->where('id', $r->id)->update(['steps' => json_encode($steps)]);
        });
    }

    public function down(): void
    {
        Schema::table('campaign_steps', fn (Blueprint $t) => $t->dropColumn('text'));
        Schema::table('keyword_rules', fn (Blueprint $t) => $t->dropColumn(['trigger', 'conditions', 'steps', 'daily_hits']));
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn('business'));
    }
};
