<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Off-server backups: one row per run, and the media files already uploaded (incremental). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remote_backup_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 20);            // scheduled | manual
            $table->string('status', 12);             // running | ok | failed
            $table->string('snapshot', 20)->nullable(); // Ymd-His (UTC)
            $table->unsignedBigInteger('db_bytes')->default(0);
            $table->unsignedInteger('media_uploaded')->default(0);
            $table->unsignedBigInteger('media_bytes')->default(0);
            $table->unsignedInteger('media_total')->default(0);
            $table->unsignedInteger('pruned')->default(0);
            $table->string('error', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'finished_at']);
        });

        Schema::create('remote_backup_files', function (Blueprint $table) {
            $table->string('path', 500)->primary();
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('mtime');
            $table->char('sha256', 64);
            $table->timestamp('uploaded_at');
            $table->timestamp('missing_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_backup_files');
        Schema::dropIfExists('remote_backup_runs');
    }
};
