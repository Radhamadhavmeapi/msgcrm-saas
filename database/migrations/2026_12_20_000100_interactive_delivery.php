<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interactive messages (buttons / list / CTA): their structure on the message (drawn like WhatsApp in Live Chat),
 * a log of how each one went out (native / fallback / text / failed) for the success rate in Admin → System, and a
 * per-number switch to text menus for 24 h after 3 native failures in a row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $t) {
            $t->json('interactive')->nullable()->after('body');
        });
        Schema::table('wa_numbers', function (Blueprint $t) {
            $t->timestamp('interactive_text_until')->nullable();
        });
        Schema::create('interactive_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $t->string('wa_message_id', 128)->nullable();
            $t->string('kind', 16);     // buttons | cta | list
            $t->string('mode', 8);      // auto | native | text (what was asked)
            $t->string('result', 10);   // native | fallback | text | failed (what happened)
            $t->string('error', 191)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['wa_number_id', 'id']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interactive_sends');
        Schema::table('wa_numbers', fn (Blueprint $t) => $t->dropColumn('interactive_text_until'));
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn('interactive'));
    }
};
