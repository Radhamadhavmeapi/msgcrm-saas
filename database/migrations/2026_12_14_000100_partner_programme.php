<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Partner Programme (docs/PARTNERS.md): partner plans, partner state on the existing resellers table,
 * wholesale charges, payouts, add-on fulfilment, referral attribution, read-only workspaces and partner
 * applications on marketing leads. Existing resellers become "legacy" until an admin assigns a plan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_plans', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 40)->unique();
            $t->string('name', 80);
            $t->string('type', 20);                                   // referral | reseller | whitelabel
            $t->decimal('fee', 10, 2)->default(0);                    // before GST
            $t->unsignedSmallInteger('term_months')->nullable();      // null = no fixed term
            $t->unsignedInteger('included_accounts')->default(0);     // Starter accounts valid for the term
            $t->decimal('wholesale_starter_year', 10, 2)->nullable();
            $t->decimal('wholesale_premium_year', 10, 2)->nullable();
            $t->decimal('wholesale_starter_month', 10, 2)->nullable(); // reseller plan only
            $t->decimal('wholesale_premium_month', 10, 2)->nullable();
            $t->json('conditions')->nullable();                       // rules for the daily conditions job
            $t->string('conditions_summary', 500)->nullable();
            $t->boolean('priority_support')->default(false);
            $t->boolean('android_app_included')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        $now = now();
        $wl = ['first_window_days' => 90, 'first_window_min_paid' => 3, 'min_live_paid' => 1, 'sleep_after_days' => 60, 'activation_on_first_paid' => true];
        DB::table('partner_plans')->insert([
            ['slug' => 'referral', 'name' => 'Referral', 'type' => 'referral', 'fee' => 0, 'term_months' => null, 'included_accounts' => 0, 'wholesale_starter_year' => null, 'wholesale_premium_year' => null, 'wholesale_starter_month' => null, 'wholesale_premium_month' => null, 'conditions' => null, 'conditions_summary' => 'No conditions. Earn commission on customers you refer.', 'priority_support' => false, 'android_app_included' => false, 'sort' => 1],
            ['slug' => 'reseller', 'name' => 'Reseller', 'type' => 'reseller', 'fee' => 0, 'term_months' => 12, 'included_accounts' => 0, 'wholesale_starter_year' => 2999, 'wholesale_premium_year' => 3999, 'wholesale_starter_month' => 349, 'wholesale_premium_month' => 449, 'conditions' => null, 'conditions_summary' => 'No conditions. MsgCRM brand.', 'priority_support' => false, 'android_app_included' => false, 'sort' => 2],
            ['slug' => 'free-whitelabel', 'name' => 'Free White-label', 'type' => 'whitelabel', 'fee' => 0, 'term_months' => 12, 'included_accounts' => 0, 'wholesale_starter_year' => 3499, 'wholesale_premium_year' => 4499, 'wholesale_starter_month' => null, 'wholesale_premium_month' => null, 'conditions' => json_encode($wl), 'conditions_summary' => 'Goes live with your first paid customer. At least 3 paid customers within 90 days, then at least 1 live paid customer. Your domain sleeps after 60 days with no live paid customer.', 'priority_support' => false, 'android_app_included' => false, 'sort' => 3],
            ['slug' => 'paid-whitelabel', 'name' => 'Paid White-label', 'type' => 'whitelabel', 'fee' => 24999, 'term_months' => 12, 'included_accounts' => 10, 'wholesale_starter_year' => 2499, 'wholesale_premium_year' => 3499, 'wholesale_starter_month' => null, 'wholesale_premium_month' => null, 'conditions' => null, 'conditions_summary' => 'No conditions. Includes 10 Starter accounts for 12 months.', 'priority_support' => false, 'android_app_included' => false, 'sort' => 4],
            ['slug' => 'whitelabel-2yr', 'name' => '2-Year White-label', 'type' => 'whitelabel', 'fee' => 44999, 'term_months' => 24, 'included_accounts' => 25, 'wholesale_starter_year' => 2499, 'wholesale_premium_year' => 3499, 'wholesale_starter_month' => null, 'wholesale_premium_month' => null, 'conditions' => json_encode(['min_live_paid' => 1, 'sleep_after_days' => 60]), 'conditions_summary' => 'One payment for 24 months, 25 Starter accounts included, priority support and a branded Android app. Your domain sleeps after 60 days with no live paid customer. No refund.', 'priority_support' => true, 'android_app_included' => true, 'sort' => 5],
        ]);
        DB::table('partner_plans')->update(['is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

        Schema::table('resellers', function (Blueprint $t) {
            $t->foreignId('partner_plan_id')->nullable()->after('status')->constrained('partner_plans')->nullOnDelete();
            $t->string('partner_status', 20)->default('legacy')->after('partner_plan_id'); // applied|active|warning|domain_sleeping|suspended|legacy
            $t->foreignId('pending_partner_plan_id')->nullable()->after('partner_status')->constrained('partner_plans')->nullOnDelete(); // downgrade at term end
            $t->timestamp('partner_started_at')->nullable();
            $t->timestamp('partner_term_ends_at')->nullable();
            $t->timestamp('activated_at')->nullable();                // free white-label: first paid customer
            $t->unsignedInteger('included_accounts_total')->default(0);
            $t->unsignedInteger('included_accounts_used')->default(0);
            $t->string('wholesale_interval', 10)->default('year');    // year | month (reseller plan only)
            $t->string('referral_code', 16)->nullable()->unique();
            $t->decimal('commission_balance', 12, 2)->default(0);
            $t->string('agreement_version', 20)->nullable();
            $t->timestamp('agreement_accepted_at')->nullable();
            $t->boolean('conditions_waived')->default(false);
            $t->timestamp('warning_since')->nullable();
            $t->string('warning_reason', 120)->nullable();
            $t->timestamp('no_live_paid_since')->nullable();
            $t->timestamp('domain_sleeping_at')->nullable();
            $t->unsignedBigInteger('application_lead_id')->nullable();
        });

        Schema::table('reseller_brandings', function (Blueprint $t) {
            $t->string('support_whatsapp', 32)->nullable();
            $t->string('terms_url', 255)->nullable();
            $t->string('privacy_url', 255)->nullable();
            $t->string('mail_from_name', 80)->nullable();
        });

        Schema::table('workspaces', function (Blueprint $t) {
            $t->string('partner_tier', 10)->nullable();               // starter | premium (partner-billed customers)
            $t->string('partner_interval', 10)->nullable();           // year | month
            $t->timestamp('partner_paid_until')->nullable();          // wholesale paid up to (live paid while in the future)
            $t->timestamp('partner_trial_ends_at')->nullable();
            $t->boolean('partner_auto_renew')->default(true);
            $t->timestamp('read_only_at')->nullable();
            $t->string('read_only_reason', 40)->nullable();
            $t->timestamp('first_paid_at')->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('referred_by_reseller_id')->nullable()->constrained('resellers')->nullOnDelete();
            $t->timestamp('referred_at')->nullable();
        });

        Schema::create('partner_charges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete(); // the customer account (null = partner fee / add-on)
            $t->string('kind', 24);                // partner_fee | wholesale | renewal | tier_upgrade | addon | upgrade
            $t->string('description', 255);
            $t->string('tier', 10)->nullable();    // starter | premium
            $t->string('addon', 30)->nullable();
            $t->timestamp('period_start')->nullable();
            $t->timestamp('period_end')->nullable();
            $t->decimal('list_amount', 10, 2)->default(0);   // before volume discount
            $t->unsignedTinyInteger('discount_pct')->default(0);
            $t->decimal('amount', 10, 2);                    // before GST
            $t->boolean('used_included')->default(false);
            $t->string('status', 12)->default('pending');    // pending | paid | waived | cancelled
            $t->timestamp('due_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->json('meta')->nullable();
            $t->timestamps();
            $t->index(['reseller_id', 'status']);
            $t->index(['status', 'due_at']);
        });

        Schema::create('partner_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('method', 10);                        // upi | bank
            $t->text('details');                             // encrypted: UPI id or bank account
            $t->string('status', 12)->default('requested');  // requested | paid | rejected
            $t->string('reference', 100)->nullable();
            $t->string('note', 255)->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('partner_addon_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_charge_id')->nullable()->constrained()->nullOnDelete();
            $t->string('addon', 30);
            $t->string('status', 16)->default('new');        // new | in_progress | done | cancelled
            $t->string('note', 500)->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('marketing_leads', function (Blueprint $t) {
            $t->string('source', 20)->nullable()->after('form');
            $t->string('agency_name', 150)->nullable();
            $t->string('partner_plan', 30)->nullable();
            $t->string('application_status', 12)->nullable()->index(); // new | approved | rejected (partner applications)
            $t->string('application_note', 500)->nullable();
            $t->boolean('is_test')->default(false);
            $t->unsignedBigInteger('reseller_id')->nullable();         // the partner created on approval
        });
    }

    public function down(): void
    {
        Schema::table('marketing_leads', fn (Blueprint $t) => $t->dropColumn(['source', 'agency_name', 'partner_plan', 'application_status', 'application_note', 'is_test', 'reseller_id']));
        Schema::dropIfExists('partner_addon_tasks');
        Schema::dropIfExists('partner_payouts');
        Schema::dropIfExists('partner_charges');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('referred_by_reseller_id');
            $t->dropColumn('referred_at');
        });
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn(['partner_tier', 'partner_interval', 'partner_paid_until', 'partner_trial_ends_at', 'partner_auto_renew', 'read_only_at', 'read_only_reason', 'first_paid_at']));
        Schema::table('reseller_brandings', fn (Blueprint $t) => $t->dropColumn(['support_whatsapp', 'terms_url', 'privacy_url', 'mail_from_name']));
        Schema::table('resellers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('partner_plan_id');
            $t->dropConstrainedForeignId('pending_partner_plan_id');
            $t->dropColumn(['partner_status', 'partner_started_at', 'partner_term_ends_at', 'activated_at', 'included_accounts_total', 'included_accounts_used', 'wholesale_interval', 'referral_code', 'commission_balance', 'agreement_version', 'agreement_accepted_at', 'conditions_waived', 'warning_since', 'warning_reason', 'no_live_paid_since', 'domain_sleeping_at', 'application_lead_id']);
        });
        Schema::dropIfExists('partner_plans');
    }
};
