<?php

use App\Models\WaNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-number clarity in Live Chat: each number gets a nickname and one of 8 preset colours.
 * Backfill: nickname = current name (the Platform number +91 75671 25202 = "Platform"); colours assigned
 * in id order per workspace so the numbers of one workspace differ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_numbers', function (Blueprint $t) {
            $t->string('nickname', 40)->nullable()->after('name');
            $t->string('color', 12)->nullable()->after('nickname');
        });

        $colors = WaNumber::COLORS;
        $i = [];
        foreach (DB::table('wa_numbers')->orderBy('id')->get(['id', 'workspace_id', 'name', 'phone']) as $n) {
            $k = $i[$n->workspace_id] = ($i[$n->workspace_id] ?? -1) + 1;
            $nick = $n->phone === '917567125202' ? 'Platform' : ($n->name ? mb_substr($n->name, 0, 40) : null);
            DB::table('wa_numbers')->where('id', $n->id)->update(['nickname' => $nick, 'color' => $colors[$k % count($colors)]]);
        }
    }

    public function down(): void
    {
        Schema::table('wa_numbers', function (Blueprint $t) {
            $t->dropColumn(['nickname', 'color']);
        });
    }
};
