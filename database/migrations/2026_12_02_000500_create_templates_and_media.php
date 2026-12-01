<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Templates & media library (work order §4). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->nullable()->constrained('media_folders')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('thumb_path')->nullable();
            $table->string('original_name', 191);
            $table->string('mime', 100);
            $table->string('kind', 12); // image | video | audio | document
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'kind']);
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 12); // text | image | video | audio | document | location | contact | poll
            $table->text('body')->nullable(); // text or caption, with {{variables}} and {spin|tax}
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->json('payload')->nullable(); // location / contact / poll details
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'type']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('max_storage_mb')->nullable()->after('max_contacts');
        });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('max_storage_mb'));
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('media');
        Schema::dropIfExists('media_folders');
    }
};
