<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quick Send + Campaigns (work order §5, §6). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('kind', 10)->default('bulk'); // quick | bulk | drip
            $table->string('status', 12)->default('draft'); // draft | scheduled | running | paused | completed | cancelled
            $table->string('status_reason', 60)->nullable();
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->json('content')->nullable(); // free text: {text, media_id}
            $table->json('variants')->nullable(); // A/B: [{key, template_id, weight}]
            $table->json('number_ids');
            $table->json('settings')->nullable(); // delays, caps, batch pause, window, timezone
            $table->json('audience')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('paused_until')->nullable();
            $table->string('tick_token', 32)->nullable();
            $table->timestamp('last_tick_at')->nullable();
            $table->unsignedInteger('sent_since_pause')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            foreach (['total', 'sent', 'delivered', 'read', 'replied', 'failed', 'skipped'] as $c) {
                $table->unsignedInteger($c)->default(0);
            }
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'status']);
            $table->index(['status', 'last_tick_at']);
        });

        Schema::create('campaign_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->unsignedInteger('delay_minutes')->default(0);
            $table->timestamps();
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->char('variant', 1)->nullable();
            $table->foreignId('wa_number_id')->nullable()->constrained('wa_numbers')->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending | sending | waiting | sent | delivered | read | replied | failed | skipped
            $table->unsignedTinyInteger('step')->default(0);
            $table->timestamp('next_at')->nullable();
            $table->string('error', 120)->nullable();
            $table->unsignedBigInteger('message_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'phone']);
            $table->index(['campaign_id', 'status', 'next_at']);
            $table->index(['workspace_id', 'phone', 'sent_at']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->unsignedBigInteger('campaign_id')->nullable()->after('contact_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('campaign_id'));
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaign_steps');
        Schema::dropIfExists('campaigns');
    }
};
