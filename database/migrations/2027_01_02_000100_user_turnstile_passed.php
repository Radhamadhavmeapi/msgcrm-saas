<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the account passed the human check (Turnstile). Until then (and until the email is verified) it cannot connect
 * numbers, send or use the API. Accounts that already exist and are in good standing are treated as checked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('turnstile_passed_at')->nullable()->after('email_verified_at');
        });
        DB::table('users')->whereNull('suspended_at')->update(['turnstile_passed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('turnstile_passed_at');
        });
    }
};
