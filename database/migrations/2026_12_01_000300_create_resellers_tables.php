<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 63)->unique();
            $table->string('status', 16)->default('active')->index();
            // Commercial limits set by the super admin (null = unlimited).
            $table->unsignedInteger('max_workspaces')->nullable();
            $table->unsignedInteger('max_numbers')->nullable();
            $table->unsignedBigInteger('monthly_message_pool')->nullable();
            $table->decimal('credits', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('reseller_brandings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('app_name');
            $table->string('logo_path')->nullable();
            $table->string('favicon_path')->nullable();
            $table->string('primary_color', 7)->nullable();
            $table->string('support_email')->nullable();
            $table->string('support_phone', 32)->nullable();
            $table->string('footer_text', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('reseller_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique();
            $table->string('verification_token', 64);
            $table->timestamp('verified_at')->nullable();
            // pending | issuing | active | failed  (automation lands in M7)
            $table->string('ssl_status', 16)->default('pending');
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        // SQLite (tests) cannot add foreign keys to existing tables.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->foreign('reseller_id')->references('id')->on('resellers')->nullOnDelete();
            });
            Schema::table('workspaces', function (Blueprint $table) {
                $table->foreign('reseller_id')->references('id')->on('resellers')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('workspaces', fn (Blueprint $table) => $table->dropForeign(['reseller_id']));
            Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['reseller_id']));
        }

        Schema::dropIfExists('reseller_domains');
        Schema::dropIfExists('reseller_brandings');
        Schema::dropIfExists('resellers');
    }
};
