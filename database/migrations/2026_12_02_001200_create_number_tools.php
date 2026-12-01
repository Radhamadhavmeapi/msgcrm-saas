<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Number & profile tools (work order §12). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wa_number_id')->constrained('wa_numbers')->cascadeOnDelete();
            $table->string('type', 8); // text | image | video
            $table->text('text')->nullable();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('background', 7)->default('#128C7E');
            $table->foreignId('tag_id')->nullable()->constrained('tags')->nullOnDelete(); // null = all subscribed contacts
            $table->timestamp('scheduled_at')->nullable();
            $table->string('status', 10)->default('scheduled'); // scheduled | sent | failed | cancelled
            $table->unsignedInteger('audience')->default(0);
            $table->string('error', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('warmups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->json('number_ids');
            $table->string('status', 10)->default('active'); // active | paused | completed
            $table->unsignedTinyInteger('days')->default(14);
            $table->unsignedSmallInteger('start_volume')->default(6); // messages per number on day 1
            $table->unsignedSmallInteger('max_volume')->default(40);
            $table->date('started_on');
            $table->date('last_day')->nullable();
            $table->unsignedInteger('sent_today')->default(0);
            $table->unsignedInteger('sent_total')->default(0);
            $table->timestamp('next_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warmups');
        Schema::dropIfExists('status_posts');
    }
};
