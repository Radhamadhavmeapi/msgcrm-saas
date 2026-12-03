<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin alerts (Admin → System → Admin alerts): who gets platform alerts and a delivery log.
 * Senders, quiet hours, the event matrix and template overrides live in settings (admin_alerts.*).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_alert_recipients', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 10);               // email | whatsapp
            $t->string('address', 190);              // e-mail, or E.164 digits for WhatsApp
            $t->string('label', 80)->nullable();
            $t->boolean('enabled')->default(true);
            $t->json('groups')->nullable();          // null = every group
            $t->timestamps();
            $t->unique(['channel', 'address']);
        });

        Schema::create('admin_alert_deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('event', 40)->index();
            $t->string('channel', 10);               // email | whatsapp | inapp | push
            $t->string('recipient', 190);
            $t->string('status', 12)->index();       // queued | sent | failed | bundled | fallback | skipped
            $t->string('subject', 255)->nullable();
            $t->text('body')->nullable();            // WhatsApp text, or the email's plain text
            $t->json('payload')->nullable();         // what is needed to retry (vars, url, fields)
            $t->boolean('critical')->default(false);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->foreignId('bundle_id')->nullable();  // bundled rows point at the row that carried the combined message
            $t->timestamp('send_after')->nullable(); // quiet hours
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['channel', 'status', 'send_after']);
            $t->index('created_at');
        });

        // Start from the alert settings that existed before (Admin → Settings → Alerts).
        $now = now();
        $emails = array_filter(array_map('trim', explode(',', (string) DB::table('settings')->where('key', 'alerts.emails')->value('value'))));
        foreach (array_unique([...$emails, 'webstore028@gmail.com']) as $e) {
            if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
                DB::table('admin_alert_recipients')->insertOrIgnore(['channel' => 'email', 'address' => mb_strtolower($e), 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $phones = array_filter(array_map(fn ($p) => preg_replace('/\D/', '', $p), explode(',', (string) DB::table('settings')->where('key', 'alerts.whatsapp_to')->value('value'))));
        foreach (array_unique([...$phones, '919167696213']) as $p) {
            if (strlen($p) >= 8 && strlen($p) <= 15) {
                DB::table('admin_alert_recipients')->insertOrIgnore(['channel' => 'whatsapp', 'address' => $p, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (($old = DB::table('settings')->where('key', 'alerts.whatsapp_number_id')->value('value')) && ! DB::table('settings')->where('key', 'admin_alerts.sender_number_id')->exists()) {
            DB::table('settings')->insert(['key' => 'admin_alerts.sender_number_id', 'value' => $old, 'is_encrypted' => false, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alert_deliveries');
        Schema::dropIfExists('admin_alert_recipients');
    }
};
