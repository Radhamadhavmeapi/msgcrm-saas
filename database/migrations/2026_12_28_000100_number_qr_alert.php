<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_numbers', function (Blueprint $table) {
            // When the admin was told "new number added but QR not scanned" (sent once per number).
            $table->timestamp('unscanned_alerted_at')->nullable()->after('first_linked_at');
        });
    }

    public function down(): void
    {
        Schema::table('wa_numbers', fn (Blueprint $table) => $table->dropColumn('unscanned_alerted_at'));
    }
};
