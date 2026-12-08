<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner/Admin can skip the payment/OTP confirm for 30 days ("Don't ask again"), per workspace. Agents always confirm. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_user', function (Blueprint $table) {
            $table->timestamp('sensitive_confirm_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_user', function (Blueprint $table) {
            $table->dropColumn('sensitive_confirm_until');
        });
    }
};
