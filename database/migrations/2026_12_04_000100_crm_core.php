<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch B, CRM core: pipelines + stages, deals (line items, activity, files), products, companies,
 * lead score, task reminders, shared/private saved views, CRM-style Live Chat (statuses, snooze,
 * star, SLA, CSAT, round-robin with availability and working hours).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('color', 7)->default('#0ea5e9');
            $table->unsignedTinyInteger('probability')->default(0); // %
            $table->string('type', 8)->default('open'); // open | won | lost
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('automations')->nullable(); // actions run when a deal enters the stage
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('domain', 150)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('address', 300)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('sku', 60)->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0); // GST %
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('pipeline_stages')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->decimal('value', 14, 2)->default(0);
            $table->string('currency', 3)->default('INR');
            $table->date('expected_close_on')->nullable();
            $table->unsignedTinyInteger('probability')->nullable(); // null = the stage's probability
            $table->string('source', 32)->nullable();
            $table->string('status', 8)->default('open'); // open | won | lost (from the stage type)
            $table->string('close_reason', 120)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('stage_entered_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'pipeline_id', 'stage_id']);
            $table->index(['workspace_id', 'status', 'expected_close_on']);
        });

        Schema::create('deal_tag', function (Blueprint $table) {
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['deal_id', 'tag_id']);
        });

        Schema::create('deal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('deal_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 24); // created, stage, won, lost, reopened, value, owner, note, task, item, file, quotation, automation, payment
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['deal_id', 'id']);
        });

        Schema::create('deal_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('page', 24); // contacts | deals | inbox
            $table->string('name', 60);
            $table->json('filters');
            $table->boolean('shared')->default(false);
            $table->timestamps();
            $table->index(['workspace_id', 'page']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('company')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('score')->default(0)->after('company_id');
            $table->timestamp('last_incoming_at')->nullable();
            $table->index(['workspace_id', 'score']);
        });

        // Tasks may belong to a deal or stand alone (My tasks). Separate ALTER: MariaDB rejects a new
        // foreign key in the same statement as a column change.
        Schema::table('contact_tasks', fn (Blueprint $table) => $table->unsignedBigInteger('contact_id')->nullable()->change());
        Schema::table('contact_tasks', function (Blueprint $table) {
            $table->foreignId('deal_id')->nullable()->after('contact_id')->constrained()->cascadeOnDelete();
            $table->text('notes')->nullable()->after('title');
            $table->timestamp('remind_at')->nullable()->after('due_at');
            $table->timestamp('reminded_at')->nullable()->after('remind_at');
            $table->index(['workspace_id', 'done_at', 'due_at']);
        });

        Schema::table('contact_notes', function (Blueprint $table) {
            $table->foreignId('deal_id')->nullable()->after('contact_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->boolean('starred')->default(false);
            $table->timestamp('snoozed_until')->nullable();
            $table->timestamp('opened_at')->nullable();          // start of the current open period (SLA)
            $table->timestamp('first_response_at')->nullable();  // first agent reply in this period
            $table->unsignedInteger('first_response_seconds')->nullable();
            $table->unsignedInteger('resolution_seconds')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('csat_requested_at')->nullable();
            $table->unsignedTinyInteger('csat_score')->nullable();
            $table->timestamp('csat_at')->nullable();
            $table->index(['workspace_id', 'status', 'snoozed_until']);
        });

        Schema::table('workspace_user', function (Blueprint $table) {
            $table->boolean('available')->default(true);  // Live Chat availability toggle
            $table->json('working_hours')->nullable();     // {"mon":["09:00","18:00"],...}; null = always
            $table->timestamp('last_assigned_at')->nullable(); // round-robin fairness
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->json('crm_settings')->nullable();
        });
    }

    public function down(): void
    {
        // MariaDB may be using our composite (workspace_id, ...) index for the workspace_id foreign key;
        // give that key its own index first so the composite one can be dropped.
        foreach (['contacts', 'contact_tasks', 'conversations'] as $table) {
            if (! Schema::hasIndex($table, $table.'_workspace_id_foreign')) {
                Schema::table($table, fn (Blueprint $t) => $t->index('workspace_id', $table.'_workspace_id_foreign'));
            }
        }
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn('crm_settings'));
        Schema::table('workspace_user', fn (Blueprint $t) => $t->dropColumn(['available', 'working_hours', 'last_assigned_at']));
        Schema::table('conversations', function (Blueprint $t) {
            $t->dropIndex(['workspace_id', 'status', 'snoozed_until']);
            $t->dropColumn(['starred', 'snoozed_until', 'opened_at', 'first_response_at', 'first_response_seconds', 'resolution_seconds', 'assigned_at', 'csat_requested_at', 'csat_score', 'csat_at']);
        });
        Schema::table('contact_notes', fn (Blueprint $t) => $t->dropConstrainedForeignId('deal_id'));
        Schema::table('contact_tasks', function (Blueprint $t) {
            $t->dropIndex(['workspace_id', 'done_at', 'due_at']);
            $t->dropConstrainedForeignId('deal_id');
            $t->dropColumn(['notes', 'remind_at', 'reminded_at']);
        });
        Schema::table('contacts', function (Blueprint $t) {
            $t->dropIndex(['workspace_id', 'score']);
            $t->dropConstrainedForeignId('company_id');
            $t->dropColumn(['score', 'last_incoming_at']);
        });
        foreach (['saved_views', 'deal_files', 'deal_activities', 'deal_items', 'deal_tag', 'deals', 'products', 'companies', 'pipeline_stages', 'pipelines'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
