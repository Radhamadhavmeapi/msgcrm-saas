<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Background exports: built by a queued job, announced in the bell, downloadable for 24 hours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 32);
            $t->string('format', 8);
            $t->json('params')->nullable();
            $t->string('status', 12)->default('queued'); // queued | running | done | failed
            $t->string('file_name', 160)->nullable();
            $t->string('file_path', 255)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->unsignedInteger('rows')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
            $t->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
