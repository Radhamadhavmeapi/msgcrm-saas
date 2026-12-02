<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Groups: welcome, moderation, keyword replies, join/leave tracking, analytics, post pacing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_groups', function (Blueprint $t) {
            $t->boolean('locked')->default(false)->after('announce');
            $t->boolean('welcome_enabled')->default(false)->after('locked');
            $t->text('welcome_text')->nullable()->after('welcome_enabled');
            $t->boolean('auto_reply')->default(false)->after('welcome_text');
            $t->json('moderation')->nullable()->after('auto_reply');
            $t->json('admins')->nullable()->after('moderation'); // member JIDs + phones that are group admins
            $t->timestamp('admins_synced_at')->nullable()->after('admins');
        });

        Schema::create('group_member_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_group_id')->constrained('wa_groups')->cascadeOnDelete();
            $t->string('phone', 20)->nullable();
            $t->string('member_jid', 64)->nullable();
            $t->string('action', 10); // join | leave | promote | demote
            $t->string('by_phone', 20)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['wa_group_id', 'created_at']);
        });

        Schema::create('group_moderation_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_group_id')->constrained('wa_groups')->cascadeOnDelete();
            $t->string('phone', 20)->nullable();
            $t->string('member_jid', 64)->nullable();
            $t->string('name', 100)->nullable();
            $t->string('reason', 10); // link | spam
            $t->string('action', 10); // deleted | warned | removed | failed
            $t->string('excerpt', 200)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['wa_group_id', 'created_at']);
            $t->index(['wa_group_id', 'member_jid', 'action']);
        });

        Schema::create('group_daily_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wa_group_id')->constrained('wa_groups')->cascadeOnDelete();
            $t->date('date');
            $t->unsignedInteger('size')->default(0);
            $t->unsignedInteger('joins')->default(0);
            $t->unsignedInteger('leaves')->default(0);
            $t->unsignedInteger('messages')->default(0);
            $t->unsignedInteger('moderated')->default(0);
            $t->unique(['wa_group_id', 'date']);
        });

        Schema::table('group_posts', function (Blueprint $t) {
            $t->unsignedSmallInteger('delay_min')->default(15)->after('repeat');
            $t->unsignedSmallInteger('delay_max')->default(45)->after('delay_min');
        });

        Schema::table('wa_numbers', function (Blueprint $t) {
            $t->unsignedInteger('group_daily_cap')->nullable()->after('daily_cap'); // posts to groups per day
        });
    }

    public function down(): void
    {
        Schema::table('wa_numbers', fn (Blueprint $t) => $t->dropColumn('group_daily_cap'));
        Schema::table('group_posts', fn (Blueprint $t) => $t->dropColumn(['delay_min', 'delay_max']));
        Schema::dropIfExists('group_daily_stats');
        Schema::dropIfExists('group_moderation_logs');
        Schema::dropIfExists('group_member_events');
        Schema::table('wa_groups', fn (Blueprint $t) => $t->dropColumn(['locked', 'welcome_enabled', 'welcome_text', 'auto_reply', 'moderation', 'admins', 'admins_synced_at']));
    }
};
