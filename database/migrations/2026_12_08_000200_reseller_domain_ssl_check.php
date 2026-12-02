<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reseller_domains', function (Blueprint $table) {
            // Result of a real TLS handshake (domains:check-ssl), separate from the provisioning status.
            $table->timestamp('ssl_valid_until')->nullable()->after('ssl_status');
            $table->timestamp('ssl_checked_at')->nullable()->after('ssl_valid_until');
            $table->string('ssl_check_error', 300)->nullable()->after('ssl_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('reseller_domains', fn (Blueprint $table) => $table->dropColumn(['ssl_valid_until', 'ssl_checked_at', 'ssl_check_error']));
    }
};
