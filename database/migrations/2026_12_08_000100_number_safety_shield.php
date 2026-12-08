<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Number Safety Shield: a number's safety pause, and sticky number assignment lookups. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_numbers', function (Blueprint $t) {
            $t->timestamp('safety_paused_at')->nullable()->after('sending_paused_at');
            $t->string('safety_reason', 40)->nullable()->after('safety_paused_at');
            // Signals are counted from here (set on "Resume"), so old sends cannot pause it again at once.
            $t->timestamp('safety_since')->nullable()->after('safety_reason');
        });
        Schema::table('campaign_recipients', function (Blueprint $t) {
            $t->index(['wa_number_id', 'updated_at'], 'campaign_recipients_number_recent');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_recipients', fn (Blueprint $t) => $t->dropIndex('campaign_recipients_number_recent'));
        Schema::table('wa_numbers', fn (Blueprint $t) => $t->dropColumn(['safety_paused_at', 'safety_reason', 'safety_since']));
    }
};
