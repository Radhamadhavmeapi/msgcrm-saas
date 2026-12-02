<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Batch D: admin 360 pages, workspace overrides, sessions, support tickets, reseller ledger, changelog. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $t) {
            $t->json('feature_overrides')->nullable(); // {"features": {"api": true}, "limits": {"max_numbers": 10}}
            $t->timestamp('sending_suspended_at')->nullable();
            $t->string('sending_suspended_reason', 200)->nullable();
            $t->unsignedInteger('throttle_per_hour')->nullable(); // abuse throttle: messages / hour for the workspace
            $t->timestamp('abuse_reviewed_until')->nullable(); // hide from the abuse list until then
        });

        Schema::table('users', function (Blueprint $t) {
            $t->json('admin_tags')->nullable();
            $t->timestamp('changelog_seen_at')->nullable();
        });

        Schema::table('resellers', function (Blueprint $t) {
            $t->decimal('commission_rate', 5, 2)->default(0); // % of customer payments credited to the reseller
            $t->boolean('customers_keep_working')->default(false); // when the reseller is suspended (false = old behaviour: domain unavailable)
        });

        Schema::table('announcements', function (Blueprint $t) {
            $t->json('reseller_ids')->nullable()->after('plan_ids'); // null = all; 0 = direct customers
            $t->json('roles')->nullable()->after('reseller_ids'); // owner | admin | agent | viewer
            $t->string('display', 10)->default('banner')->after('show_banner'); // banner | modal | none
            $t->boolean('in_changelog')->default(false)->after('display');
        });
        \Illuminate\Support\Facades\DB::table('announcements')->where('show_banner', false)->update(['display' => 'none']);

        Schema::create('login_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->string('device', 120)->nullable();
            $t->string('location', 100)->nullable();
            $t->boolean('success')->default(true);
            $t->foreignId('impersonated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('user_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('session_id', 128)->unique();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->string('device', 120)->nullable();
            $t->string('location', 100)->nullable();
            $t->timestamp('last_activity')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'revoked_at']);
        });

        Schema::create('admin_notes', function (Blueprint $t) {
            $t->id();
            $t->morphs('notable'); // user | workspace | reseller
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->boolean('pinned')->default(false);
            $t->timestamps();
        });

        Schema::create('reseller_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('type', 12); // commission | credit | debit | payout
            $t->decimal('amount', 12, 2);
            $t->decimal('balance_after', 12, 2);
            $t->string('description', 255)->nullable();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['reseller_id', 'created_at']);
        });

        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete(); // handled by this reseller until escalated
            $t->string('subject', 160);
            $t->string('category', 20); // billing | numbers | sending | technical | account | other
            $t->string('priority', 10)->default('normal'); // low | normal | high | urgent
            $t->string('status', 12)->default('open'); // open | pending (waiting on customer) | resolved | closed
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('escalated_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('sla_due_at')->nullable();
            $t->timestamp('last_customer_reply_at')->nullable();
            $t->timestamp('last_staff_reply_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'sla_due_at']);
            $t->index(['reseller_id', 'status']);
        });

        Schema::create('support_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('side', 10); // customer | staff | system
            $t->boolean('internal')->default(false); // staff-only note
            $t->text('body');
            $t->json('attachments')->nullable(); // [{path, name, size, mime}]
            $t->timestamps();
        });

        Schema::create('canned_replies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); // null = platform
            $t->string('title', 100);
            $t->text('body');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canned_replies');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('reseller_ledger');
        Schema::dropIfExists('admin_notes');
        Schema::dropIfExists('user_sessions');
        Schema::dropIfExists('login_events');
        Schema::table('announcements', fn (Blueprint $t) => $t->dropColumn(['reseller_ids', 'roles', 'display', 'in_changelog']));
        Schema::table('resellers', fn (Blueprint $t) => $t->dropColumn(['commission_rate', 'customers_keep_working']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['admin_tags', 'changelog_seen_at']));
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn(['feature_overrides', 'sending_suspended_at', 'sending_suspended_reason', 'throttle_per_hour', 'abuse_reviewed_until']));
    }
};
