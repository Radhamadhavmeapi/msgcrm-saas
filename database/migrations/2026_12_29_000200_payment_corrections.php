<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Manual payment details (payment date, method, GST mode, proration lines) and credit notes: an issued invoice is never overwritten. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('reviewed_at');
            $table->json('meta')->nullable()->after('notes');
        });
        Schema::table('invoices', function (Blueprint $table) {
            // A corrected payment has several documents (invoice, credit note, new invoice): payment_id is no longer unique.
            $table->index('payment_id', 'invoices_payment_id_index');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_payment_id_unique');
            $table->string('type', 12)->default('invoice')->after('number'); // invoice | credit_note
            $table->foreignId('credits_invoice_id')->nullable()->after('type')->constrained('invoices')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('issued_at'); // set when a credit note cancels it
        });
        Schema::table('workspaces', function (Blueprint $table) {
            $table->json('scheduled_plan')->nullable()->after('plan_expires_at'); // a downgrade waiting for the next renewal
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('scheduled_plan'));
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credits_invoice_id');
            $table->dropColumn(['type', 'cancelled_at']);
        });
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['paid_at', 'meta']));
    }
};
