<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every WhatsApp engine start the watchdog sees: planned (deploy) or not, and why (Admin → System, unplanned-restart alerts). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('engine_restarts', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at')->unique();
            $table->boolean('planned')->default(false);
            $table->string('reason', 20);             // deploy | memory | crash | manual | unknown
            $table->unsignedInteger('memory_mb')->nullable(); // engine memory last seen before the restart
            $table->text('detail')->nullable();
            $table->string('source', 20)->default('watchdog'); // watchdog | backfill
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engine_restarts');
    }
};
