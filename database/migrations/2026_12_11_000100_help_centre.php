<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admin edits of a guide (Admin → Help centre). The Markdown file in resources/docs stays the default.
        Schema::create('help_article_overrides', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60);
            $t->string('locale', 5);
            $t->string('title', 160);
            $t->string('summary', 300)->nullable();
            $t->mediumText('body');
            $t->boolean('hidden')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['slug', 'locale']);
        });

        // "Was this helpful?" votes. One vote per visitor per guide (fingerprint = hashed user id or IP + UA).
        Schema::create('help_feedback', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->index();
            $t->string('locale', 5);
            $t->boolean('helpful');
            $t->string('comment', 1000)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->char('fingerprint', 64);
            $t->string('source', 10)->default('public'); // public | app
            $t->timestamps();
            $t->unique(['slug', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_feedback');
        Schema::dropIfExists('help_article_overrides');
    }
};
