<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-ups (Admin → Sales & growth → Follow-ups): one row per direct MsgCRM person (a website lead that has not
 * signed up, or a direct sign-up), refreshed by Followups::sync(), plus every follow-up message sent to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('followup_people', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);                                   // lead | user
            $t->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('marketing_lead_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('workspace_id')->nullable()->index();
            $t->string('name', 150)->nullable();
            $t->string('business', 150)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('phone', 30)->nullable()->index();
            $t->string('source', 20)->default('direct');              // ad | organic | direct
            $t->string('source_detail', 250)->nullable();
            $t->json('stages')->nullable();                           // current stage keys
            $t->json('stage_since')->nullable();                      // stage => ISO time it was entered
            $t->unsignedSmallInteger('trial_days_left')->nullable();
            $t->string('optin', 10)->default('email');                // in | email | out
            $t->string('optin_manual', 10)->nullable();               // in | out (set by an admin)
            $t->boolean('had_demo')->default(false);
            $t->timestamp('signed_up_at')->nullable()->index();
            $t->timestamp('first_seen_at')->nullable();               // lead date or sign-up date
            $t->timestamp('last_contacted_at')->nullable();
            $t->unsignedInteger('sent_count')->default(0);
            $t->timestamp('first_followup_at')->nullable();
            $t->timestamp('snoozed_until')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->string('done_reason', 20)->nullable();                // done | not_interested
            $t->timestamp('replied_at')->nullable();
            $t->timestamp('auto_stopped_at')->nullable();
            $t->string('auto_stop_reason', 20)->nullable();           // replied | paid | done
            $t->timestamp('paid_at')->nullable();
            $t->decimal('revenue', 12, 2)->default(0);                // approved platform payments after the first follow-up
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });

        Schema::create('followup_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('followup_person_id')->constrained('followup_people')->cascadeOnDelete();
            $t->string('channel', 10);                                // whatsapp | email
            $t->string('stage', 30)->nullable();                      // template used
            $t->string('rule_id', 40)->nullable();                    // automation rule, null = manual
            $t->boolean('bulk')->default(false);
            $t->string('subject', 200)->nullable();
            $t->text('body');
            $t->string('to', 190);
            $t->string('status', 12)->default('queued')->index();     // queued | sent | delivered | read | failed | cancelled
            $t->string('error', 300)->nullable();
            $t->unsignedBigInteger('message_id')->nullable();         // messages row (WhatsApp) for delivery status
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sent_at')->nullable()->index();
            $t->timestamps();
            $t->index(['followup_person_id', 'rule_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followup_messages');
        Schema::dropIfExists('followup_people');
    }
};
