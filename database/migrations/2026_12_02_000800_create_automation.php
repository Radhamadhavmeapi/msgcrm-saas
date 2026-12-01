<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Automation (work order §8). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->unique()->constrained('wa_numbers')->cascadeOnDelete();
            $table->json('settings'); // welcome, away + business hours, holiday, missed call
            $table->timestamps();
        });

        Schema::create('keyword_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('match_type', 12); // exact | contains | starts_with | regex
            $table->json('keywords');
            $table->json('number_ids')->nullable(); // null = all numbers
            $table->string('reply_type', 10)->default('text'); // none | text | template
            $table->text('reply_text')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->json('actions')->nullable(); // tag_ids, stage_id, assign_to, opt
            $table->integer('priority')->default(0);
            $table->unsignedInteger('cooldown_minutes')->default(0);
            $table->boolean('stop_processing')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'is_active', 'priority']);
        });

        Schema::create('scheduled_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->foreignId('wa_number_id')->nullable()->constrained('wa_numbers')->nullOnDelete();
            $table->json('audience'); // contact_ids | segment_id | phones
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->text('text')->nullable();
            $table->string('recurrence', 10)->default('once'); // once | daily | weekly | monthly
            $table->string('time', 5); // HH:MM in timezone
            $table->unsignedTinyInteger('weekday')->nullable(); // 0 = Sunday
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('status', 10)->default('active'); // active | paused | done
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->unsignedInteger('runs')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'next_run_at']);
        });

        Schema::create('date_greetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('field_key', 50); // a date custom field, e.g. birthday
            $table->foreignId('wa_number_id')->nullable()->constrained('wa_numbers')->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->text('text')->nullable();
            $table->string('time', 5)->default('10:00');
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->boolean('is_active')->default(true);
            $table->date('last_run_on')->nullable();
            $table->unsignedInteger('sent_total')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['date_greetings', 'scheduled_messages', 'keyword_rules', 'number_automations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
