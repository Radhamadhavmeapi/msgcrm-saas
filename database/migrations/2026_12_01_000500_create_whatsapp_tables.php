<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('connect_method', 16); // qr | pairing_code
            $table->string('phone', 20)->nullable()->index();
            $table->string('name', 100)->nullable();
            // pending | qr | pairing | connecting | connected | disconnected | logged_out
            $table->string('status', 20)->default('pending')->index();
            $table->string('last_error', 100)->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedInteger('hourly_cap')->nullable();
            $table->unsignedInteger('daily_cap')->nullable();
            $table->unsignedTinyInteger('health_score')->default(100);
            $table->timestamps();
            $table->softDeletes();
        });

        // Engine-owned auth state (written by engine/src/store/mariadb.ts). Encrypted at rest.
        // Rows are archived (archived_at), never deleted.
        Schema::create('wa_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->restrictOnDelete();
            $table->longText('creds')->nullable();
            $table->boolean('registered')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->string('archive_reason', 32)->nullable();
            $table->timestamps();
            $table->index(['wa_number_id', 'archived_at']);
        });

        Schema::create('wa_session_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_session_id')->constrained('wa_sessions')->restrictOnDelete();
            $table->string('type', 64);
            $table->string('key_id', 191);
            $table->longText('value');
            $table->timestamp('updated_at')->nullable();
            $table->unique(['wa_session_id', 'type', 'key_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->unsignedBigInteger('contact_id')->nullable()->index(); // contacts arrive in M3
            $table->string('direction', 8); // in | out
            $table->string('type', 24)->default('text');
            $table->text('body')->nullable();
            $table->unsignedBigInteger('media_id')->nullable();
            $table->string('wa_message_id', 128)->nullable();
            $table->string('remote_phone', 20)->nullable()->index();
            $table->string('remote_name', 100)->nullable();
            // received | queued | sent | delivered | read | failed
            $table->string('status', 16);
            $table->string('source', 16); // incoming | test | quick_send | campaign | auto_reply | keyword | api
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['wa_number_id', 'wa_message_id']);
            $table->index(['workspace_id', 'direction', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('wa_session_keys');
        Schema::dropIfExists('wa_sessions');
        Schema::dropIfExists('wa_numbers');
    }
};
