<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_numbers', function (Blueprint $table) {
            $table->timestamp('down_alerted_at')->nullable()->after('unscanned_alerted_at');
        });
    }

    public function down(): void
    {
        Schema::table('wa_numbers', fn (Blueprint $table) => $table->dropColumn('down_alerted_at'));
    }
};
