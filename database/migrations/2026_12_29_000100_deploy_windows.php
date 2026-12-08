<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Planned engine restarts during deploys: reconnects inside these windows are not drops and don't lower uptime or health. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deploy_windows', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at')->index();
            $table->timestamp('ended_at')->nullable();
            $table->string('commit', 40)->nullable();
            $table->string('source', 20)->default('deploy'); // deploy | backfill
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deploy_windows');
    }
};
