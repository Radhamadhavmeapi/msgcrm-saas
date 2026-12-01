<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AI features (work order §10). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 191);
            $table->string('type', 10); // file | url | text
            $table->string('location', 500)->nullable(); // storage path or URL
            $table->string('status', 12)->default('pending'); // pending | ready | failed
            $table->string('error', 255)->nullable();
            $table->unsignedInteger('chunks')->default(0);
            $table->unsignedInteger('characters')->default(0);
            $table->timestamps();
        });

        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_source_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->longText('embedding')->nullable(); // JSON float array (OpenAI embeddings only)
            $table->timestamps();
            $table->index(['workspace_id', 'knowledge_source_id']);
        });

        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 30);
            $table->string('model', 80);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('max_ai_tokens_month')->nullable()->after('max_api_calls_month');
        });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('max_ai_tokens_month'));
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('knowledge_sources');
    }
};
