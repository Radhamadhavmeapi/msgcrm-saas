<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Integrations: WooCommerce, Shopify, generic webhook, Google Sheets (work order §15). Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); // woocommerce | shopify | webhook | sheets
            $table->string('name', 120);
            $table->string('token', 40)->unique();
            $table->text('secret')->nullable(); // encrypted, for signature checks
            $table->foreignId('wa_number_id')->nullable()->constrained('wa_numbers')->nullOnDelete();
            $table->json('settings')->nullable(); // rules per event, tag, create_contacts
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('events_count')->default(0);
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('status', 10); // processed | ignored | failed
            $table->string('summary', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['integration_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_events');
        Schema::dropIfExists('integrations');
    }
};
