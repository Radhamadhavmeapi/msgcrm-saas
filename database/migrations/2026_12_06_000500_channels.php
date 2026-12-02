<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp Channels: the ones you created or linked, and their scheduled / recurring posts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_channels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $t->string('jid', 64);
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->string('invite', 64)->nullable();
            $t->unsignedInteger('followers')->nullable();
            $t->string('role', 16)->nullable(); // OWNER | ADMIN | SUBSCRIBER | GUEST
            $t->boolean('verified')->default(false);
            $t->json('followers_history')->nullable(); // {"2026-12-02": 1520, …} (last 60 days)
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['wa_number_id', 'jid']);
        });

        Schema::create('channel_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_channel_id')->constrained('wa_channels')->cascadeOnDelete();
            $t->string('type', 8); // text | image | video | link
            $t->text('text')->nullable();
            $t->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->string('repeat', 8)->default('none'); // none | daily | weekly
            $t->timestamp('scheduled_at')->nullable();
            $t->string('status', 10)->default('scheduled'); // scheduled | sending | sent | failed | cancelled
            $t->string('error', 200)->nullable();
            $t->string('wa_message_id', 64)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->unsignedInteger('runs')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_posts');
        Schema::dropIfExists('wa_channels');
    }
};
