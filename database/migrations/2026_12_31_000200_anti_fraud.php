<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anti-fraud hints (Settings → Safety, all on by default): WhatsApp name / photo change history, risky-message
 * banner and suspicious-number flag on chats, known-customer badge, profile-photo hash for "same photo as".
 * Everything stays inside one workspace.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_identity_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('field', 16); // name | photo
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['contact_id', 'created_at']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->char('wa_photo_hash', 16)->nullable();
            $table->timestamp('known_customer_at')->nullable();
            $table->index(['workspace_id', 'wa_photo_hash']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->string('risk_reason', 32)->nullable();
            $table->timestamp('risk_at')->nullable();
            $table->string('suspicious', 16)->nullable(); // foreign | blocked
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn(['risk_reason', 'risk_at', 'suspicious']));
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'wa_photo_hash']);
            $table->dropColumn(['wa_photo_hash', 'known_customer_at']);
        });
        Schema::dropIfExists('contact_identity_changes');
    }
};
