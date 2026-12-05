<?php

use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform WhatsApp number (PlatformWhatsApp): one sender (+ optional fallback) for every platform WhatsApp message.
 *  - admin_alert_deliveries records which number sent a WhatsApp alert and its WhatsApp message id;
 *  - the old per-feature numbers (followups.sender_number_id, billing.reminder_number_id) are retired;
 *  - live: main = +91 75671 25202, fallback = +91 91523 46237, only when those numbers exist in the master
 *    admin workspace and are not deleted (a fresh / test database is left alone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_alert_deliveries', function (Blueprint $t) {
            $t->unsignedBigInteger('sender_number_id')->nullable()->after('bundle_id');
            $t->string('wa_message_id', 100)->nullable()->after('sender_number_id');
        });

        DB::table('settings')->whereIn('key', ['followups.sender_number_id', 'billing.reminder_number_id'])->delete();

        $owner = DB::table('users')->where('email', 'superadmin@msgcrm.in')->value('id');
        $find = fn (string $phone) => $owner ? DB::table('wa_numbers')->whereNull('deleted_at')->where('phone', $phone)
            ->whereIn('workspace_id', DB::table('workspaces')->where('owner_id', $owner)->pluck('id'))->value('id') : null;
        $main = $find('917567125202');
        $fallback = $find('919152346237');
        if ($main) {
            $now = now();
            foreach (['admin_alerts.sender_number_id' => $main, 'admin_alerts.fallback_number_id' => $fallback] as $key => $id) {
                if ($id) {
                    DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $id, 'is_encrypted' => false, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        Settings::flush();
    }

    public function down(): void
    {
        Schema::table('admin_alert_deliveries', function (Blueprint $t) {
            $t->dropColumn(['sender_number_id', 'wa_message_id']);
        });
        DB::table('settings')->where('key', 'admin_alerts.fallback_number_id')->delete();
        Settings::flush();
    }
};
