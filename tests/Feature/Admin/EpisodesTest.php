<?php

use App\Models\AuditLog;
use App\Models\Episode;
use App\Models\User;
use App\Support\Episodes\EpisodeMedia;
use App\Support\Episodes\Episodes;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin → Website → Episodes and the public episodes API (App\Support\Episodes). ffmpeg and GitHub are faked:
 * ffmpeg "writes" its output file, GitHub answers 204.
 */

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    Storage::fake('public');
    config(['msgsaas.landing.token' => 'test-token-123', 'msgsaas.landing.repo' => 'acme/landing']);
    Http::fake(['api.github.com/*' => Http::response(null, 204)]);
    // ffmpeg / ffprobe: the probe says 40 s; ffmpeg writes a small file at its last argument
    Process::fake(function (PendingProcess $p) {
        $cmd = (array) $p->command;
        if (str_contains(implode(' ', $cmd), 'ffprobe')) {
            return Process::result("40.0\n");
        }
        if (in_array('ffmpeg', $cmd, true)) {
            file_put_contents(end($cmd), str_repeat('x', 2048));
        }

        return Process::result('');
    });
});

/** A tiny file that sniffs as MP4. */
function fakeMp4(string $name = 'EP01.mp4'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'mp4');
    file_put_contents($path, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 200));

    return new UploadedFile($path, $name, 'video/mp4', null, true);
}

function uploadVideo($test, Episode $e): void
{
    $test->post("/admin/episodes/{$e->id}/upload/video", ['upload_id' => 'abcdefabcdefabcdef12', 'index' => 0, 'total' => 1, 'file' => fakeMp4()])
        ->assertOk()->assertJsonPath('done', true)->assertJsonPath('episode.video_status', 'queued');
}

test('only super admins open Episodes; the page lists videos, next number, types and storage', function () {
    $this->actingAs(User::factory()->create())->get('/admin/episodes')->assertForbidden();

    Episode::create(['video_type' => 'episode', 'episode_no' => 4, 'title' => 'Missed calls', 'slug' => 'missed-calls']);
    $this->actingAs($this->admin)->get('/admin/episodes')->assertInertia(fn (Assert $p) => $p->component('admin/episodes')
        ->where('nextNo', 5)->where('episodes.0.label', 'EP 04')->has('types', 3)->where('types.1.key', 'tutorial')->has('storageBytes')->has('rebuild'));
});

test('create, validate and number: next free number, duplicates and bad links refused, other types have no number', function () {
    $this->actingAs($this->admin);
    $this->postJson('/admin/episodes', ['title' => 'Missed calls & lost leads', 'industry' => 'Retail shops'])->assertOk()
        ->assertJsonPath('episode.episode_no', 1)->assertJsonPath('episode.slug', 'ep-01-missed-calls-and-lost-leads')->assertJsonPath('episode.status', 'draft');
    $this->postJson('/admin/episodes', ['title' => 'Again', 'episode_no' => 1])->assertStatus(422)->assertJsonValidationErrors('episode_no');
    $this->postJson('/admin/episodes', ['title' => 'X', 'instagram_url' => 'https://evil.test/reel/x'])->assertStatus(422)->assertJsonValidationErrors('instagram_url');
    $this->postJson('/admin/episodes', ['title' => 'X', 'youtube_url' => 'https://youtube.com/nope'])->assertStatus(422)->assertJsonValidationErrors('youtube_url');
    $this->postJson('/admin/episodes', ['title' => 'X', 'industry' => 'Not in the list'])->assertStatus(422)->assertJsonValidationErrors('industry');
    $this->postJson('/admin/episodes', ['title' => 'How to import', 'video_type' => 'tutorial', 'episode_no' => 7,
        'youtube_url' => 'https://www.youtube.com/watch?v=ABCDEFGHIJK', 'facebook_url' => 'https://www.facebook.com/msgcrm.in/videos/1'])
        ->assertOk()->assertJsonPath('episode.episode_no', null)->assertJsonPath('episode.label', 'Tutorial')->assertJsonPath('episode.slug', 'how-to-import');

    expect(AuditLog::where('action', 'admin.episode_created')->count())->toBe(2);
});

test('a chunked 100 MB-class upload is compressed by the worker: original removed, frame cover, bitrate aims at ~4 MB', function () {
    $this->actingAs($this->admin);
    $e = Episodes::create(['title' => 'Missed calls'], $this->admin);
    uploadVideo($this, $e);
    $original = $e->fresh()->video_original;
    expect(Storage::disk('local')->exists($original))->toBeTrue();

    Artisan::call('episodes:work');
    $e->refresh();
    expect($e->video_status)->toBe('ready')->and($e->video_original)->toBeNull()->and($e->duration_sec)->toBe(40.0)
        ->and($e->cover_auto)->toBeTrue()->and(Storage::disk('local')->exists($original))->toBeFalse();
    Storage::disk('public')->assertExists($e->video_file);
    expect(Episodes::publicRow($e))->video_source->toBe('mp4')->youtube_embed_url->toBeNull();
    Storage::disk('public')->assertExists($e->cover_file);
    expect($e->video_file)->toStartWith('episodes/ep-01-')->toEndWith('.mp4');
    Process::assertRan(fn ($p) => in_array('libx264', (array) $p->command, true) && in_array('+faststart', (array) $p->command, true)
        && in_array('scale=720:1280:force_original_aspect_ratio=decrease,pad=720:1280:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1', (array) $p->command, true));

    // ~4 MB target: 40 s → ~743 kb/s; very short / very long videos stay inside 400 kb/s – 2.5 Mb/s (a long one may pass 5 MB)
    expect(EpisodeMedia::videoBitrate(40))->toBe(742861)->and(EpisodeMedia::videoBitrate(5))->toBe(2500000)->and(EpisodeMedia::videoBitrate(300))->toBe(400000);

    // A file that is not a video is refused by its content
    $bad = UploadedFile::fake()->createWithContent('EP02.mp4', 'just text, not a video at all......');
    $this->post("/admin/episodes/{$e->id}/upload/video", ['upload_id' => 'zzzzzzzzzzzzzzzzzzzz', 'index' => 0, 'total' => 1, 'file' => $bad])->assertStatus(302);
});

test('publish → public API (filters, pagination, CORS) → GitHub rebuild with the token; unpublish clears the cache', function () {
    $this->actingAs($this->admin);
    $a = Episodes::create(['title' => 'Missed calls', 'industry' => 'Retail shops', 'feature' => 'Campaigns', 'youtube_url' => 'https://youtu.be/ABCDEFGHIJK'], $this->admin);
    $b = Episodes::create(['title' => 'Draft only'], $this->admin);
    $this->postJson("/admin/episodes/{$b->id}/publish", ['when' => 'now'])->assertStatus(422); // no video, no YouTube link
    $this->postJson("/admin/episodes/{$a->id}/publish", ['when' => 'now'])->assertOk()->assertJsonPath('episode.status', 'published');

    $this->getJson('/api/public/episodes', ['Origin' => 'https://msgcrm.in'])->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://msgcrm.in')->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'ep-01-missed-calls')->assertJsonPath('meta.total', 1)
        ->assertJsonPath('filters.industries', ['Retail shops'])->assertJsonPath('social.instagram', 'https://www.instagram.com/msgcrm.in/')
        ->assertJsonPath('social.youtube', 'https://www.youtube.com/playlist?list=PLC35L9IoDTqOLYnbqbs5Znd1WDQydjG40');
    $this->getJson('/api/public/episodes?industry=Travel')->assertJsonCount(0, 'data');
    $this->getJson('/api/public/episodes', ['Origin' => 'https://evil.test'])->assertForbidden();
    $this->getJson('/api/public/episodes/ep-01-missed-calls')->assertOk()->assertJsonPath('data.title', 'Missed calls')
        ->assertJsonPath('data.video_source', 'youtube')->assertJsonPath('data.youtube_id', 'ABCDEFGHIJK')->assertJsonPath('data.video_url', null)
        ->assertJsonPath('data.youtube_embed_url', 'https://www.youtube-nocookie.com/embed/ABCDEFGHIJK');
    $this->getJson("/api/public/episodes/ep-02-{$b->slug}")->assertNotFound();

    // The queued rebuild goes out with the next worker run: one dispatch, token in the header only
    Artisan::call('episodes:work');
    Http::assertSent(fn ($r) => $r->url() === 'https://api.github.com/repos/acme/landing/dispatches' && $r['event_type'] === 'episodes-updated'
        && $r->hasHeader('Authorization', 'Bearer test-token-123'));
    expect(DB::table('episode_rebuilds')->where('status', 'sent')->count())->toBe(1)
        ->and(DB::table('episode_rebuilds')->pluck('error')->filter()->implode(' '))->not->toContain('test-token-123');

    $this->postJson("/admin/episodes/{$a->id}/unpublish")->assertOk();
    $this->getJson('/api/public/episodes')->assertJsonCount(0, 'data');
});

test('scheduling is in IST and the worker publishes when due; a moved live episode keeps its old address', function () {
    $this->actingAs($this->admin);
    $this->travelTo('2026-12-16 00:00:00'); // 05:30 IST
    $e = Episodes::create(['title' => 'Missed calls', 'youtube_url' => 'https://youtu.be/ABCDEFGHIJK'], $this->admin);
    $this->postJson("/admin/episodes/{$e->id}/publish", ['when' => 'schedule', 'at' => '2026-12-16T09:00'])->assertOk()->assertJsonPath('episode.status', 'scheduled');
    expect($e->fresh()->publish_at->toDateTimeString())->toBe('2026-12-16 03:30:00');

    $this->travelTo('2026-12-16 03:31:00');
    Artisan::call('episodes:work');
    expect($e->fresh()->status)->toBe('published');

    $this->putJson('/admin/episodes/renumber', ['order' => [['id' => $e->id, 'episode_no' => 9]]])->assertOk();
    $this->getJson('/api/public/episodes/ep-01-missed-calls')->assertStatus(301)->assertJsonPath('redirect', 'ep-09-missed-calls');
    $this->getJson('/api/public/episodes')->assertJsonPath('redirects.0', ['from' => 'ep-01-missed-calls', 'to' => 'ep-09-missed-calls']);
});

test('views count once per visitor per day', function () {
    $e = Episode::create(['video_type' => 'episode', 'episode_no' => 1, 'title' => 'A', 'slug' => 'a', 'status' => 'published', 'published_at' => now()]);
    $this->postJson("/api/public/episodes/{$e->id}/view")->assertJsonPath('counted', true);
    $this->postJson("/api/public/episodes/{$e->id}/view")->assertJsonPath('counted', false);
    expect($e->fresh()->views)->toBe(1);
});

test('YouTube playlist import: drafts numbered by date (oldest = EP 1), duplicates skipped on re-run', function () {
    $feed = fn (array $ids) => '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">'
        .implode('', array_map(fn ($id, $date) => "<entry><yt:videoId>{$id}</yt:videoId><title>Video {$id}</title><published>{$date}</published>"
            ."<media:group><media:description>About {$id}</media:description><media:thumbnail url=\"https://i.ytimg.com/vi/{$id}/hqdefault.jpg\" width=\"480\" height=\"360\"/></media:group></entry>", array_keys($ids), $ids))
        .'</feed>';
    Http::fake(['www.youtube.com/feeds/*' => Http::sequence()
        ->push($feed(['BBBBBBBBBBB' => '2026-12-06T07:00:00+00:00', 'AAAAAAAAAAA' => '2026-12-04T07:00:00+00:00']))
        ->push($feed(['CCCCCCCCCCC' => '2026-12-08T07:00:00+00:00', 'BBBBBBBBBBB' => '2026-12-06T07:00:00+00:00', 'AAAAAAAAAAA' => '2026-12-04T07:00:00+00:00']))]);

    $this->actingAs($this->admin)->postJson('/admin/episodes/import-youtube', ['playlist' => 'https://www.youtube.com/playlist?list=PLC35L9IoDTqOLYnbqbs5Znd1WDQydjG40'])
        ->assertOk()->assertJsonPath('found', 2)->assertJsonPath('imported.0.episode_no', 1)->assertJsonPath('imported.0.title', 'Video AAAAAAAAAAA');
    $this->postJson('/admin/episodes/import-youtube', ['playlist' => 'PLC35L9IoDTqOLYnbqbs5Znd1WDQydjG40'])
        ->assertOk()->assertJsonPath('skipped', 2)->assertJsonCount(1, 'imported')->assertJsonPath('imported.0.episode_no', 3);

    $first = Episode::where('youtube_id', 'AAAAAAAAAAA')->first();
    expect($first->status)->toBe('draft')->and($first->youtube_url)->toBe('https://www.youtube.com/watch?v=AAAAAAAAAAA')
        ->and($first->description)->toBe('About AAAAAAAAAAA')->and($first->coverUrl())->toBe('https://i.ytimg.com/vi/AAAAAAAAAAA/hqdefault.jpg')
        ->and($first->youtube_published_at->toDateString())->toBe('2026-12-04');
});

test('bulk upload makes a draft for a new number; the quick-edit grid saves good rows and reports bad ones', function () {
    $this->actingAs($this->admin);
    expect(Episodes::numberFromName('EP01.mp4'))->toBe(1)->and(Episodes::numberFromName('EP 1.mp4'))->toBe(1)
        ->and(Episodes::numberFromName('ep-01.mp4'))->toBe(1)->and(Episodes::numberFromName('intro.mp4'))->toBeNull();

    $this->post('/admin/episodes/bulk-upload', ['episode_no' => 3, 'kind' => 'video', 'name' => 'EP03.mp4', 'upload_id' => 'bulkbulkbulkbulk0003', 'index' => 0, 'total' => 1, 'file' => fakeMp4('EP03.mp4')])
        ->assertOk()->assertJsonPath('created', true)->assertJsonPath('episode.label', 'EP 03')->assertJsonPath('episode.status', 'draft');

    $e = Episode::first();
    $other = Episodes::create(['title' => 'Other'], $this->admin);
    $this->putJson('/admin/episodes/grid', ['rows' => [
        ['id' => $e->id, 'instagram_url' => 'https://www.instagram.com/reel/ABC123xyz/', 'industry' => 'Travel', 'feature' => 'Campaigns'],
        ['id' => $other->id, 'instagram_url' => 'not a link'],
    ]])->assertStatus(422)->assertJsonPath('saved', 1)->assertJsonStructure(['errors' => [(string) $other->id]]);
    expect($e->fresh())->industry->toBe('Travel')->instagram_url->toBe('https://www.instagram.com/reel/ABC123xyz/');
});
