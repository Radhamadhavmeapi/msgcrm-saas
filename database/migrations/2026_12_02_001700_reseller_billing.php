<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reseller payment settings (encrypted), invoice profile, and who collects each payment (work order §17). Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            $table->text('payment_settings')->nullable(); // encrypted JSON: upi, bank, razorpay keys, manual
            $table->json('invoice_profile')->nullable(); // company_name, gstin, state_code, address, invoice_prefix
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('collected_by_reseller')->default(false)->after('reseller_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('collected_by_reseller'));
        Schema::table('resellers', fn (Blueprint $t) => $t->dropColumn(['payment_settings', 'invoice_profile']));
    }
};
