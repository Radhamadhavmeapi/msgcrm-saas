<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-user notification preferences and onboarding state (work order §19). Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_prefs')->nullable(); // {kind: {email: bool, whatsapp: bool}}
            $table->json('onboarding')->nullable(); // {tour_done: bool, checklist_hidden: bool}
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['notification_prefs', 'onboarding']));
    }
};
