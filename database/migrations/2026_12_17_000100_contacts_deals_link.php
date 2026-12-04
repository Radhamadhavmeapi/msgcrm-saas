<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contacts ↔ deals (docs/CONTACTS_DEALS.md):
 *  - contacts.stage_auto: the contact stage was last set by the contact/deal sync rules (shows a small "auto" icon;
 *    cleared by any manual stage change).
 *  - users.crm_prefs: per-user, per-workspace board filters and the last pipeline used for "Add to pipeline".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->boolean('stage_auto')->default(false)->after('lifecycle_stage_id');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->json('crm_prefs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('stage_auto'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('crm_prefs'));
    }
};
