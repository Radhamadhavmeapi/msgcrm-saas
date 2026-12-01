<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform settings (Admin -> Settings). Secret values are encrypted with APP_KEY.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->longText('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Plans (PLAN §5). reseller_id null = platform plan. Checkout/billing arrive in M7.
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('price', 10, 2)->default(0);
            $table->string('currency', 3)->default('INR');
            $table->string('interval', 16)->default('month'); // month | year | lifetime
            $table->unsignedInteger('max_numbers')->nullable();
            $table->unsignedBigInteger('max_messages_month')->nullable();
            $table->unsignedInteger('max_contacts')->nullable();
            $table->unsignedInteger('max_agents')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('workspaces', function (Blueprint $table) {
                $table->foreign('plan_id')->references('id')->on('plans')->nullOnDelete();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropSoftDeletes());

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('workspaces', fn (Blueprint $table) => $table->dropForeign(['plan_id']));
        }

        Schema::dropIfExists('plans');
        Schema::dropIfExists('settings');
    }
};
