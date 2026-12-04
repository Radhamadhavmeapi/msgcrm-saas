<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Workspace sticker library: stickers received in Live Chat (de-duplicated by file hash) and stickers the team made. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stickers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $t->char('hash', 64);
            $t->boolean('animated')->default(false);
            $t->string('tag', 40)->nullable();
            $t->boolean('favourite')->default(false);
            $t->string('source', 16); // received | made
            $t->unsignedInteger('use_count')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'hash']);
            $t->index(['workspace_id', 'last_used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stickers');
    }
};
