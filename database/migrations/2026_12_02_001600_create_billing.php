<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Billing: yearly prices, coupons, payments, GST invoices, add-ons, renewal tracking (work order §16). Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->decimal('price_yearly', 10, 2)->nullable()->after('price');
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->json('billing_profile')->nullable(); // legal_name, gstin, state_code, address, email
            $table->json('addons')->nullable(); // extra_numbers, extra_messages (per month, until plan expiry)
            $table->string('renewal_stage', 16)->nullable(); // last reminder sent: d7 | d3 | d1 | expired | paused
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('type', 8); // percent | fixed
            $table->decimal('value', 10, 2);
            $table->json('plan_ids')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used')->default(0);
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['reseller_id', 'code']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 8); // plan | wallet | addon
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('interval', 8)->nullable(); // month | year
            $table->json('addons')->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('currency', 3)->default('INR');
            $table->string('method', 10); // razorpay | upi | bank | manual | wallet
            $table->string('status', 10)->default('pending'); // pending | review | approved | rejected | failed
            $table->string('reference', 120)->nullable(); // UTR / Razorpay payment id / cheque no
            $table->string('gateway_order_id', 64)->nullable()->unique();
            $table->string('proof_path')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['workspace_id', 'id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number', 32)->unique();
            $table->json('seller');
            $table->json('buyer');
            $table->json('lines');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('cgst', 12, 2)->default(0);
            $table->decimal('sgst', 12, 2)->default(0);
            $table->decimal('igst', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('currency', 3)->default('INR');
            $table->timestamp('issued_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('coupons');
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn(['billing_profile', 'addons', 'renewal_stage']));
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('price_yearly'));
    }
};
