<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Live Chat shared inbox (work order §7). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('name', 150)->nullable();
            $table->string('status', 10)->default('open'); // open | resolved
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_message_preview', 200)->nullable();
            $table->string('last_direction', 3)->nullable();
            $table->timestamp('awaiting_since')->nullable(); // oldest unanswered incoming message
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['wa_number_id', 'phone']);
            $table->index(['workspace_id', 'status', 'last_message_at']);
            $table->index(['workspace_id', 'assigned_to']);
        });

        Schema::create('chat_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('color', 7)->default('#6366f1');
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('chat_label_conversation', function (Blueprint $table) {
            $table->foreignId('chat_label_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->primary(['chat_label_id', 'conversation_id']);
        });

        Schema::create('conversation_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('quick_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('shortcut', 30);
            $table->string('title', 80);
            $table->text('body');
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'shortcut']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('sent_by')->nullable()->after('source')->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('reply_to_message_id')->nullable()->after('sent_by');
            $table->unsignedInteger('response_seconds')->nullable()->after('reply_to_message_id');
            $table->index(['wa_number_id', 'remote_phone', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['wa_number_id', 'remote_phone', 'id']);
            $table->dropConstrainedForeignId('sent_by');
            $table->dropColumn(['reply_to_message_id', 'response_seconds']);
        });
        foreach (['quick_replies', 'conversation_notes', 'chat_label_conversation', 'chat_labels', 'conversations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
