<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Episodes (Admin → Website → Episodes, App\Support\Episodes): short vertical videos for the landing site (msgcrm.in),
 * which reads them from the public API (/api/public/episodes) and is rebuilt by a GitHub repository_dispatch.
 *
 *   episodes           one row per video. Only type "episode" has an episode_no (unique among episodes; NULL for the rest).
 *   episode_tags       the editable industry / feature lists.
 *   episode_views      one row per video, day and visitor (a hash; no IP stored).
 *   episode_redirects  an address a live video had before its number or type changed → that video (listed as redirects in the public API).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('episodes', function (Blueprint $table) {
            $table->id();
            $table->string('video_type', 40)->default('episode'); // App\Enums\VideoType
            $table->unsignedSmallInteger('episode_no')->nullable()->unique();
            $table->string('slug', 120)->default(''); // fixed once the video has been live
            $table->string('title', 160)->default('');
            $table->text('description')->nullable();
            $table->string('industry', 60)->nullable();
            $table->string('feature', 60)->nullable();
            $table->string('instagram_url', 500)->nullable();
            $table->string('youtube_url', 500)->nullable();
            $table->string('youtube_id', 20)->nullable()->unique(); // set by the YouTube playlist import: re-runs skip it
            $table->string('facebook_url', 500)->nullable();
            $table->string('thumbnail_url', 500)->nullable(); // YouTube thumbnail, used while there is no cover
            $table->timestamp('youtube_published_at')->nullable(); // when it went up on YouTube (import)
            $table->string('help_slug', 60)->nullable(); // help centre guide (resources/docs)
            $table->mediumText('transcript')->nullable();
            $table->string('status', 12)->default('draft'); // draft | scheduled | published
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('published_at')->nullable(); // first time it went live
            $table->boolean('show_on_home')->default(true);
            $table->string('video_status', 12)->default('none'); // none | queued | compressing | ready | failed
            $table->string('video_error', 500)->nullable();
            $table->unsignedTinyInteger('video_attempts')->default(0);
            $table->timestamp('video_started_at')->nullable();
            $table->string('video_original', 160)->nullable(); // private disk, deleted once compressed
            $table->unsignedBigInteger('original_bytes')->nullable();
            $table->string('video_file', 160)->nullable(); // media disk
            $table->unsignedBigInteger('video_bytes')->nullable();
            $table->decimal('duration_sec', 8, 2)->nullable();
            $table->string('cover_file', 160)->nullable();
            $table->boolean('cover_auto')->default(false); // a frame of the video, not an uploaded image
            $table->unsignedInteger('views')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'publish_at']);
            $table->index(['video_type', 'slug']);
            $table->index('video_status');
        });

        Schema::create('episode_tags', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12); // industry | feature
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['kind', 'name']);
        });

        Schema::create('episode_views', function (Blueprint $table) {
            $table->foreignId('episode_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->char('visitor', 24);
            $table->primary(['episode_id', 'day', 'visitor']);
        });

        Schema::create('episode_redirects', function (Blueprint $table) {
            $table->string('from_slug', 200)->primary(); // an old address part (ep-04-missed-calls)
            $table->foreignId('episode_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // Landing site rebuilds (GitHub repository_dispatch "episodes-updated" on the landing repo, App\Support\Episodes\SiteRebuild)
        Schema::create('episode_rebuilds', function (Blueprint $table) {
            $table->id();
            $table->string('reason', 500)->nullable();
            $table->string('status', 12)->default('queued'); // queued | sent | failed | skipped
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        $rows = [];
        foreach (['Clinics & doctors', 'Salons & spas', 'Coaching & schools', 'Retail shops', 'Restaurants & cafes', 'Real estate', 'E-commerce', 'Travel', 'Services', 'Any business'] as $i => $name) {
            $rows[] = ['kind' => 'industry', 'name' => $name, 'sort_order' => $i + 1];
        }
        foreach (['Live Chat', 'Campaigns', 'Automation', 'Chatbots & flows', 'Templates', 'Contacts & CRM', 'Groups', 'AI replies', 'Links & widgets', 'Developer API'] as $i => $name) {
            $rows[] = ['kind' => 'feature', 'name' => $name, 'sort_order' => $i + 1];
        }
        DB::table('episode_tags')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('episode_rebuilds');
        Schema::dropIfExists('episode_redirects');
        Schema::dropIfExists('episode_views');
        Schema::dropIfExists('episode_tags');
        Schema::dropIfExists('episodes');
    }
};
