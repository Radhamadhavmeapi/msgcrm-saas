<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-number sending-safety overrides chosen by the workspace owner (null = use the workspace's). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_numbers', fn (Blueprint $t) => $t->json('safety_settings')->nullable()->after('safety_since'));
    }

    public function down(): void
    {
        Schema::table('wa_numbers', fn (Blueprint $t) => $t->dropColumn('safety_settings'));
    }
};
