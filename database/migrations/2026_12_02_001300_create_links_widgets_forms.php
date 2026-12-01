<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Click-to-chat links, website widgets and chat forms (work order §13). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 40)->unique();
            $table->string('name', 120);
            $table->string('phone', 20);
            $table->text('message')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('link_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_link_id')->constrained()->cascadeOnDelete();
            $table->string('device', 10); // mobile | tablet | desktop | bot
            $table->string('country', 2)->nullable();
            $table->string('referrer', 120)->nullable(); // host only
            $table->string('source', 10)->default('link'); // link | widget | qr | form
            $table->timestamp('created_at')->nullable();
            $table->index(['chat_link_id', 'created_at']);
        });

        Schema::create('chat_widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('key', 32)->unique();
            $table->string('name', 120);
            $table->foreignId('chat_link_id')->constrained()->cascadeOnDelete();
            $table->json('settings'); // color, position, greeting, button_text, agent_name, show_mobile, delay
            $table->timestamps();
        });

        Schema::create('chat_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 40)->unique();
            $table->string('name', 120);
            $table->json('fields'); // [{key, label, type, required}]
            $table->json('settings'); // title, description, button, phone, message, tag_id, consent_text
            $table->unsignedInteger('submissions')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['chat_forms', 'chat_widgets', 'link_clicks', 'chat_links'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
