<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team roles phase 2/3: Manager role (no schema change, role is a string), per-member number access and branch,
 * branches (groups of numbers), per-number routing mode, export log. Business hours and the outside-hours reply already live in number_automations.
 * Existing members keep full access: number_ids / branch_id stay empty (= all numbers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->index('workspace_id');
        });

        Schema::table('workspace_user', function (Blueprint $table) {
            $table->json('number_ids')->nullable(); // null = every number
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
        });

        Schema::table('workspace_invitations', function (Blueprint $table) {
            $table->json('number_ids')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
        });

        Schema::table('wa_numbers', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('routing_mode', 16)->default('off'); // off | round_robin | least_busy | sticky (hours + away reply: number_automations)
        });

        Schema::create('export_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 60);
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_logs');
        Schema::table('wa_numbers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('routing_mode');
        });
        Schema::table('workspace_invitations', fn (Blueprint $table) => $table->dropColumn(['number_ids', 'branch_id']));
        Schema::table('workspace_user', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('number_ids');
        });
        Schema::dropIfExists('branches');
    }
};
