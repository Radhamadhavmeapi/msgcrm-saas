<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp group tools (work order §11). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->string('jid', 64);
            $table->string('subject', 150)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->boolean('is_admin')->default(false);
            $table->boolean('announce')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['wa_number_id', 'jid']);
        });

        Schema::create('group_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->string('name', 120);
            $table->json('group_jids');
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->text('text')->nullable();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('repeat', 8)->default('none'); // none | daily | weekly
            $table->timestamp('scheduled_at')->nullable();
            $table->string('status', 10)->default('scheduled'); // scheduled | sending | done | cancelled
            $table->unsignedSmallInteger('cursor')->default(0);
            $table->json('results')->nullable();
            $table->unsignedInteger('runs')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_posts');
        Schema::dropIfExists('wa_groups');
    }
};
