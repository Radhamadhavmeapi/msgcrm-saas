<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Chatbot & Flow Builder (work order §9). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('status', 10)->default('draft'); // draft | active | paused
            $table->json('trigger'); // type, keywords, match, number_ids, campaign_id
            $table->json('graph'); // working copy (autosaved)
            $table->json('published_graph')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->string('escape_keyword', 30)->default('agent');
            $table->unsignedInteger('timeout_minutes')->default(60);
            $table->string('webhook_token', 48)->nullable()->unique();
            $table->unsignedInteger('entries')->default(0);
            $table->unsignedInteger('completions')->default(0);
            $table->unsignedInteger('handoffs')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('flow_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('graph');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('flow_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('status', 10)->default('active'); // active | completed | handoff | timeout | exited
            $table->json('state');
            $table->string('node', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['wa_number_id', 'phone', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('flow_node_hits', function (Blueprint $table) {
            $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $table->string('node_id', 64);
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedInteger('stops')->default(0); // sessions that ended (timeout/exit) here
            $table->primary(['flow_id', 'node_id']);
        });
    }

    public function down(): void
    {
        foreach (['flow_node_hits', 'flow_sessions', 'flow_versions', 'flows'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
