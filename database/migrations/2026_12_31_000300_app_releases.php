<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Android app releases (Admin → Android App) and the app version each user last opened (X-App-Version). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_releases', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version_code')->unique();
            $table->string('version_name', 30);
            $table->text('notes')->nullable();
            $table->string('apk_path')->nullable();
            $table->unsignedBigInteger('apk_size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedInteger('min_version_code')->nullable();
            $table->string('status', 12)->default('draft'); // draft | published
            $table->timestamp('published_at')->nullable();
            $table->string('source', 12)->default('admin'); // admin | ci
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'version_code']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('app_version_name', 30)->nullable();
            $table->unsignedInteger('app_version_code')->nullable();
            $table->timestamp('app_seen_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['app_seen_at']);
            $table->dropColumn(['app_version_name', 'app_version_code', 'app_seen_at']);
        });
        Schema::dropIfExists('app_releases');
    }
};
