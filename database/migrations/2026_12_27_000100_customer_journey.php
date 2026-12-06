<?php

use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer journey (Admin → Follow-ups → Journey, docs/FOLLOWUPS.md):
 *  - users.whatsapp_optin: the sign-up form's "Send me setup help and updates on WhatsApp" tick (null = signed up before it existed);
 *  - followup_people: consent, language, journey start (no backfill: only people whose journey started after this deploy),
 *    STOP / e-mail unsubscribe, a test flag (compressed delays) and the per-step log;
 *  - followup_messages.journey_step / journey_key: which step a message belongs to (kept apart from manual follow-ups);
 *  - followups.journey_since: the deploy time. Sign-ups, leads and payments before it never enter the journey.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('whatsapp_optin')->nullable()->after('phone');
        });
        Schema::table('followup_people', function (Blueprint $t) {
            $t->boolean('wa_consent')->nullable()->after('optin_manual');
            $t->string('locale', 8)->nullable()->after('wa_consent');
            $t->timestamp('journey_started_at')->nullable()->after('locale');
            $t->timestamp('journey_wa_off_at')->nullable()->after('journey_started_at');
            $t->timestamp('email_unsub_at')->nullable()->after('journey_wa_off_at');
            $t->boolean('journey_test')->default(false)->after('email_unsub_at');
            $t->json('journey')->nullable()->after('journey_test'); // step => {at, result, why}
        });
        Schema::table('followup_messages', function (Blueprint $t) {
            $t->string('journey_step', 4)->nullable()->after('template')->index();
            $t->string('journey_key', 40)->nullable()->after('journey_step');
            $t->index(['followup_person_id', 'journey_key']);
        });

        if (! DB::table('settings')->where('key', 'followups.journey_since')->exists()) {
            $now = now();
            DB::table('settings')->insert(['key' => 'followups.journey_since', 'value' => $now->toIso8601String(), 'is_encrypted' => false, 'created_at' => $now, 'updated_at' => $now]);
            Settings::flush();
        }
    }

    public function down(): void
    {
        Schema::table('followup_messages', function (Blueprint $t) {
            $t->dropIndex(['followup_person_id', 'journey_key']);
            $t->dropColumn(['journey_step', 'journey_key']);
        });
        Schema::table('followup_people', fn (Blueprint $t) => $t->dropColumn(['wa_consent', 'locale', 'journey_started_at', 'journey_wa_off_at', 'email_unsub_at', 'journey_test', 'journey']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('whatsapp_optin'));
    }
};
