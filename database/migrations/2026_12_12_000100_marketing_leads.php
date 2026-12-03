<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demo / partner requests from the marketing site (msgcrm.in), qualified or not a fit.
        Schema::create('marketing_leads', function (Blueprint $t) {
            $t->id();
            $t->string('form', 10);                       // demo | partner
            $t->string('status', 10)->index();            // qualified | not_fit
            $t->json('reasons')->nullable();              // why not a fit
            $t->string('name', 100);
            $t->string('business_name', 150);
            $t->string('email', 190)->index();
            $t->string('phone', 20)->index();             // E.164 digits without "+"
            $t->string('business_type', 50)->index();
            $t->string('team_size', 30)->nullable();
            $t->string('monthly_customers', 30)->nullable();
            $t->string('city', 80)->nullable();
            $t->json('interests')->nullable();
            $t->string('message', 1000)->nullable();
            $t->string('website', 200)->nullable();       // partner
            $t->string('clients_count', 30)->nullable();  // partner
            $t->json('services')->nullable();             // partner
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $c) {
                $t->string($c, 200)->nullable();
            }
            $t->string('ad_name', 200)->nullable()->index(); // utm_content, else utm_campaign
            $t->string('fbclid', 500)->nullable();
            $t->string('fbc', 500)->nullable();
            $t->string('fbp', 200)->nullable();
            $t->string('event_id', 100)->nullable();
            $t->string('page_url', 500)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->json('checks')->nullable();               // spam checks that ran (turnstile result etc.)
            $t->unsignedBigInteger('workspace_id')->nullable(); // CRM workspace the contact/deal went to
            $t->unsignedBigInteger('contact_id')->nullable();
            $t->unsignedBigInteger('deal_id')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // signed up as
            $t->timestamp('signed_up_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->decimal('paid_amount', 12, 2)->nullable();
            $t->unsignedBigInteger('payment_id')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });

        // Meta Conversions API sends (server side). Payloads are stored without the access token.
        Schema::create('meta_capi_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('marketing_lead_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event_name', 40);
            $t->string('event_id', 120);
            $t->string('status', 10)->default('pending'); // pending | sent | failed | skipped
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->unsignedInteger('events_received')->nullable();
            $t->string('fbtrace_id', 100)->nullable();
            $t->string('error', 500)->nullable();
            $t->string('test_event_code', 40)->nullable();
            $t->json('payload');
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['event_name', 'event_id']);
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_capi_events');
        Schema::dropIfExists('marketing_leads');
    }
};
