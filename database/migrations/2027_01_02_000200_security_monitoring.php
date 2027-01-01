<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security monitoring (Admin → System → Security): per-minute counters, attack incidents (pattern alerts) and the
 * notices that need the admin (instant alerts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_counters', function (Blueprint $table) {
            $table->id();
            $table->dateTime('minute');
            $table->string('metric', 32);
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['minute', 'metric']);
            $table->index(['metric', 'minute']);
        });
        Schema::create('security_incidents', function (Blueprint $table) {
            $table->id();
            $table->dateTime('started_at');
            $table->dateTime('last_hot_at');
            $table->dateTime('last_update_at');
            $table->dateTime('ended_at')->nullable()->index();
            $table->unsignedInteger('peak_10m')->default(0);
            $table->unsignedInteger('updates')->default(0);
            $table->timestamps();
        });
        Schema::create('security_notices', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 191);
            $table->text('detail')->nullable();
            $table->string('ip', 45)->nullable();
            $table->char('country', 2)->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['reviewed_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_notices');
        Schema::dropIfExists('security_incidents');
        Schema::dropIfExists('security_counters');
    }
};
