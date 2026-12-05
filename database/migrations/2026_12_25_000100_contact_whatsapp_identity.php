<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact identity in Live Chat: the WhatsApp name (pushName of incoming messages, kept apart from the
 * saved name), a locally cached profile photo, the business profile and the About text. Looked up
 * lazily for chats shown in Live Chat only, at most every 7 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->string('wa_name', 150)->nullable();
            $t->timestamp('wa_name_updated_at')->nullable();
            $t->string('wa_photo_path', 191)->nullable();
            $t->timestamp('wa_photo_checked_at')->nullable();
            $t->boolean('wa_business')->nullable();
            $t->json('wa_business_info')->nullable();
            $t->string('wa_about', 500)->nullable();
            $t->timestamp('wa_profile_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->dropColumn(['wa_name', 'wa_name_updated_at', 'wa_photo_path', 'wa_photo_checked_at', 'wa_business', 'wa_business_info', 'wa_about', 'wa_profile_checked_at']);
        });
    }
};
