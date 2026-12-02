<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Watchdog alerts to the platform admin: one row per problem (key), de-duplicated, with resolve time. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120);               // e.g. site_down:login.msgcrm.in, number_down:12
            $table->string('level', 10);              // warning | critical
            $table->string('title', 200);
            $table->string('detail', 1000)->nullable();
            $table->string('status', 10);             // pending (seen once) | active (notified) | resolved
            $table->unsignedInteger('checks')->default(1); // consecutive failing checks
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['key', 'status']);
            $table->index(['status', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_alerts');
    }
};
