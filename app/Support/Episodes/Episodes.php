<?php

namespace App\Support\Episodes;

use App\Enums\VideoType;
use App\Models\Episode;
use App\Models\User;
use App\Support\Docs\HelpCentre;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Episodes: short vertical videos the platform admin manages (Admin → Website → Episodes) for the landing site
 * (msgcrm.in, repo msgcrm-landing). The site reads them from the public API (/api/public/episodes, cached 5 minutes)
 * and is rebuilt by a GitHub repository_dispatch (SiteRebuild) whenever something visitors see changes.
 *
 *   Address   ep-NN-<slug> for an Episode, <slug> for the rest. The slug follows the title until the video has been live
 *             once, then stays. A live video whose address changes (new number or type, renumber) keeps its old one
 *             as a redirect (episode_redirects, listed in the API), never a chain.
 *   Video     EpisodeMedia: upload → private disk → compressed by `episodes:work` (ffmpeg) → storage/app/public/episodes.
 *   Views     one per visitor per video per day (episode_views; the visitor is a salted hash, no IP stored).
 *   Times     stored in UTC; the admin schedules and reads them in IST.
 */
class Episodes
{
    public const KINDS = ['industry', 'feature'];

    public const TZ = 'Asia/Kolkata';

    private const INSTAGRAM = '#^https://(www\.)?instagram\.com/(reel|reels|p)/[A-Za-z0-9_-]{5,}/?(\?\S*)?$#';

    private const YOUTUBE = '#^https://(www\.|m\.)?(youtube\.com/(watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})(\S*)$#';

    private const FACEBOOK = '#^https://(www\.|m\.|web\.)?(facebook\.com|fb\.watch)/\S+$#';

    // ----------------------------------------------------------------------------------------------------------------
    // Lists and settings

    /** @return array{industry: list<string>, feature: list<string>} */
    public static function tags(): array
    {
        $out = ['industry' => [], 'feature' => []];
        foreach (DB::table('episode_tags')->orderBy('sort_order')->orderBy('name')->get(['kind', 'name']) as $r) {
            $out[$r->kind][] = $r->name;
        }

        return $out;
    }

    /**
     * Replace one list. Videos keep the word they already have.
     *
     * @param  array<mixed>  $names
     * @return array{industry: list<string>, feature: list<string>}
     */
    public static function saveTags(string $kind, array $names): array
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        $clean = array_values(array_unique(array_filter(array_map(fn ($n) => trim((string) preg_replace('/\s+/', ' ', (string) $n)), $names), fn ($n) => $n !== '')));
        if (count($clean) > 60) {
            throw ValidationException::withMessages(['names' => __('At most 60 items.')]);
        }
        foreach ($clean as $n) {
            if (mb_strlen($n) > 60) {
                throw ValidationException::withMessages(['names' => __('Each item: at most 60 characters.')]);
            }
        }
        DB::transaction(function () use ($kind, $clean) {
            DB::table('episode_tags')->where('kind', $kind)->delete();
            DB::table('episode_tags')->insert(array_map(fn ($n, $i) => ['kind' => $kind, 'name' => $n, 'sort_order' => $i + 1], $clean, array_keys($clean)));
        });
        self::changed();

        return self::tags();
    }

    /** Social links (Admin → Settings → General → Social links), shown by the website. @return array{youtube: ?string, instagram: ?string, facebook: ?string} */
    public static function social(): array
    {
        return [
            'youtube' => Settings::get('general.social_youtube') ?: null,
            'instagram' => Settings::get('general.social_instagram') ?: null,
            'facebook' => Settings::get('general.social_facebook') ?: null,
        ];
    }

    /**
     * Help centre guides for the admin picker (English titles), with their section.
     *
     * @return list<array{slug: string, title: string, section: string}>
     */
    public static function helpGuides(): array
    {
        $sections = collect(HelpCentre::sections('en'))->pluck('title', 'id');

        return array_map(fn ($a) => ['slug' => $a['slug'], 'title' => $a['title'], 'section' => (string) ($sections[$a['section']] ?? $a['section'])],
            HelpCentre::index('en', (string) config('msgsaas.brand.app_name', 'MsgCRM')));
    }

    public static function nextNumber(): int
    {
        return (int) Episode::where('video_type', VideoType::Episode->value)->max('episode_no') + 1;
    }

    /** Something the API shows changed: new cache generation, and (when visitors see it) one landing-site rebuild. */
    public static function changed(?string $rebuildReason = null): void
    {
        Cache::forever('episodes:api:gen', (int) Cache::get('episodes:api:gen', 0) + 1);
        if ($rebuildReason !== null) {
            SiteRebuild::request($rebuildReason);
        }
    }

    public static function cacheGeneration(): int
    {
        return (int) Cache::get('episodes:api:gen', 0);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Writing

    /** @param array<string, mixed> $in */
    public static function create(array $in, ?User $by): Episode
    {
        $data = self::clean($in, null);
        $e = Episode::create([...$data, 'title' => $data['title'] ?? '', 'status' => 'draft', 'created_by' => $by?->id]);
        self::changed();

        return $e;
    }

    /** @param array<string, mixed> $in */
    public static function update(Episode $e, array $in): Episode
    {
        $before = clone $e;
        $e->fill(self::clean($in, $e));
        $dirty = $e->isDirty();
        $e->save();
        $moved = self::rememberMove($before, $e);
        if ($dirty || $moved) {
            self::changed($e->isLive() ? $e->label().' edited' : null);
        }

        return $e;
    }

    /**
     * Checked values to store. Keys missing from $in are left alone on an update.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    public static function clean(array $in, ?Episode $existing): array
    {
        $has = fn (string $k) => array_key_exists($k, $in);
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);
        $out = [];

        if ($has('video_type') || ! $existing) {
            $type = VideoType::tryFrom((string) ($in['video_type'] ?? VideoType::Episode->value));
            if (! $type) {
                $fail('video_type', __('Video type: pick one from the list.'));
            }
            $out['video_type'] = $type->value;
        }
        $type = VideoType::from($out['video_type'] ?? $existing->video_type);

        if (! $type->numbered()) {
            $out['episode_no'] = null;
        } elseif ($has('episode_no') || ! $existing || $existing->episode_no === null) {
            $raw = $in['episode_no'] ?? null;
            $n = $raw === null || $raw === '' ? self::nextNumber() : $raw;
            if (! is_numeric($n) || (int) $n != $n || $n < 1 || $n > 9999) {
                $fail('episode_no', __('Episode number: a whole number from 1 to 9999.'));
            }
            $n = (int) $n;
            if (Episode::where('video_type', VideoType::Episode->value)->where('episode_no', $n)->where('id', '<>', $existing?->id ?? 0)->exists()) {
                $fail('episode_no', __('EP :n already exists.', ['n' => Episode::pad($n)]));
            }
            $out['episode_no'] = $n;
        }

        foreach (['title' => 160, 'description' => 5000, 'transcript' => 50000] as $k => $max) {
            if ($has($k)) {
                $v = trim((string) ($in[$k] ?? ''));
                if (mb_strlen($v) > $max) {
                    $fail($k, __('At most :max characters.', ['max' => number_format($max)]));
                }
                $out[$k] = $k === 'title' ? $v : ($v === '' ? null : $v);
            }
        }

        $lists = self::tags();
        foreach (self::KINDS as $k) {
            if ($has($k)) {
                $v = trim((string) ($in[$k] ?? ''));
                if ($v !== '' && ! in_array($v, $lists[$k], true) && $existing?->{$k} !== $v) {
                    $fail($k, __('Pick one from the list (or add it to the list first).'));
                }
                $out[$k] = $v === '' ? null : $v;
            }
        }

        $links = [
            'instagram_url' => [self::INSTAGRAM, __('Use an Instagram reel or post address, e.g. https://www.instagram.com/reel/ABC123/')],
            'youtube_url' => [self::YOUTUBE, __('Use a YouTube video address, e.g. https://www.youtube.com/watch?v=ABCDEFGHIJK')],
            'facebook_url' => [self::FACEBOOK, __('Use a Facebook video or post address (https://www.facebook.com/…).')],
        ];
        foreach ($links as $k => [$re, $msg]) {
            if ($has($k)) {
                $v = trim((string) ($in[$k] ?? ''));
                if ($v !== '' && (mb_strlen($v) > 500 || ! preg_match($re, $v))) {
                    $fail($k, $msg);
                }
                $out[$k] = $v === '' ? null : $v;
            }
        }

        if ($has('help_slug')) {
            $v = trim((string) ($in['help_slug'] ?? ''));
            if ($v !== '' && ! isset(HelpCentre::files()[$v])) {
                $fail('help_slug', __('Pick a guide from the list.'));
            }
            $out['help_slug'] = $v === '' ? null : $v;
        }

        if ($has('show_on_home')) {
            $out['show_on_home'] = filter_var($in['show_on_home'], FILTER_VALIDATE_BOOLEAN);
        }

        // The address follows the title until the video has been live once. A live video keeps its slug, except an
        // "ep-12-…" slug on a video that is no longer an Episode (it would look like one): that follows the title.
        $keep = $existing && $existing->published_at && $existing->slug !== ''
            && ($type->numbered() || ! preg_match('/^ep-\d+(-|$)/', $existing->slug));
        if (! $keep) {
            $title = $out['title'] ?? $existing?->title ?? '';
            $no = $out['episode_no'] ?? $existing?->episode_no;
            $out['slug'] = self::freeSlug(self::slugify($title !== '' ? $title : trim('episode '.($no ?? ''))), $type, $existing);
        }

        return $out;
    }

    public static function slugify(string $s): string
    {
        $slug = rtrim(Str::limit(Str::slug(str_replace('&', ' and ', $s)), 70, ''), '-');

        return $slug !== '' ? $slug : 'video';
    }

    /** The 11-character id in a YouTube address, or null. */
    public static function youtubeId(?string $url): ?string
    {
        return $url && preg_match(self::YOUTUBE, $url, $m) ? $m[4] : null;
    }

    /**
     * A slug no other un-numbered video uses or used. Never "ep-<n>…" for those: "ep-12-x" → "video-ep-12-x".
     * Episodes need no check: the number keeps their address apart.
     */
    private static function freeSlug(string $base, VideoType $type, ?Episode $existing): string
    {
        if ($type->numbered()) {
            return $base;
        }
        $base = preg_match('/^ep-\d+(-|$)/', $base) ? Str::limit('video-'.$base, 80, '') : $base;
        $slug = $base;
        for ($i = 2; $i < 100; $i++) {
            $taken = Episode::where('video_type', '<>', VideoType::Episode->value)->where('slug', $slug)->where('id', '<>', $existing?->id ?? 0)->exists()
                || DB::table('episode_redirects')->where('from_slug', $slug)->where('episode_id', '<>', $existing?->id ?? 0)->exists();
            if (! $taken) {
                return $slug;
            }
            $slug = Str::limit($base, 74, '').'-'.$i;
        }

        return Str::limit($base, 70, '').'-'.Str::lower(Str::random(6));
    }

    /** A live video's address changed: the old one redirects to it. Nothing ever redirects away from a current address. */
    private static function rememberMove(Episode $before, Episode $after): bool
    {
        if (! $before->published_at) {
            return false;
        }
        $from = $before->slugPart();
        $to = $after->slugPart();
        DB::table('episode_redirects')->where('from_slug', $to)->delete();
        if ($from === $to) {
            return false;
        }
        DB::table('episode_redirects')->updateOrInsert(['from_slug' => $from], ['episode_id' => $after->id, 'created_at' => now()]);

        return true;
    }

    /**
     * Renumber Episodes: [{id, episode_no}]. The final numbers (these plus every Episode not listed) must be unique;
     * done in one transaction. A live Episode whose number changes keeps its old address as a redirect.
     *
     * @param  array<mixed>  $order
     * @return list<array{id: int, from: int|null, to: int}>
     */
    public static function renumber(array $order): array
    {
        $want = [];
        foreach ($order as $row) {
            $id = (int) ($row['id'] ?? 0);
            $n = $row['episode_no'] ?? null;
            if ($id < 1 || ! is_numeric($n) || (int) $n != $n || $n < 1 || $n > 9999) {
                throw ValidationException::withMessages(['order' => __('Episode number: a whole number from 1 to 9999.')]);
            }
            if (isset($want[$id])) {
                throw ValidationException::withMessages(['order' => __('A video is listed twice.')]);
            }
            $want[$id] = (int) $n;
        }
        if (! $want) {
            throw ValidationException::withMessages(['order' => __('Nothing to renumber.')]);
        }
        $eps = Episode::where('video_type', VideoType::Episode->value)->get()->keyBy('id');
        if (array_diff(array_keys($want), $eps->keys()->all())) {
            throw ValidationException::withMessages(['order' => __('Only Episodes have numbers.')]);
        }
        $seen = [];
        foreach ($eps as $e) {
            $n = $want[$e->id] ?? $e->episode_no;
            if ($n !== null && isset($seen[$n])) {
                throw ValidationException::withMessages(['order' => __('Two Episodes would be EP :n.', ['n' => Episode::pad($n)])]);
            }
            $seen[$n] = true;
        }
        $changed = [];
        foreach ($want as $id => $n) {
            if ($eps[$id]->episode_no !== $n) {
                $changed[] = ['id' => $id, 'from' => $eps[$id]->episode_no, 'to' => $n];
            }
        }
        if (! $changed) {
            return [];
        }
        DB::transaction(function () use ($changed) {
            foreach ($changed as $c) {
                Episode::whereKey($c['id'])->update(['episode_no' => null]);
            }
            foreach ($changed as $c) {
                Episode::whereKey($c['id'])->update(['episode_no' => $c['to']]);
            }
        });
        $live = false;
        foreach ($changed as $c) {
            self::rememberMove($eps[$c['id']], $eps[$c['id']]->fresh());
            $live = $live || $eps[$c['id']]->isLive();
        }
        self::changed($live ? 'Episodes renumbered' : null);

        return $changed;
    }

    /** A date-time the admin typed in IST ("2026-12-20T09:00"), as UTC. */
    public static function fromIst(string $value): CarbonInterface
    {
        try {
            return Carbon::parse($value, self::TZ)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['publish_at' => __('Pick a valid date and time.')]);
        }
    }

    /** Publish now, or schedule ($at, UTC, in the future). A video still compressing goes live once it is ready. */
    public static function publish(Episode $e, ?CarbonInterface $at = null): Episode
    {
        if (trim($e->title) === '') {
            throw ValidationException::withMessages(['publish' => __('Give the video a title first.')]);
        }
        $pending = in_array($e->video_status, ['queued', 'compressing'], true);
        $hasVideo = ($e->video_status === 'ready' && $e->video_file) || $e->youtube_url;
        if (! $pending && ! $hasVideo) {
            throw ValidationException::withMessages(['publish' => $e->video_status === 'failed'
                ? __('The video could not be compressed: upload it again or retry.')
                : __('Upload the video (or add a YouTube link) first.')]);
        }
        if ($at && $at->greaterThan(now()->addYear()->addDay())) {
            throw ValidationException::withMessages(['publish_at' => __('Schedule at most a year ahead.')]);
        }
        $future = $at && $at->greaterThan(now()->addSeconds(30));
        $wasLive = $e->isLive();
        if ($future || ($pending && ! $e->youtube_url && ! $e->video_file)) {
            $e->update(['status' => 'scheduled', 'publish_at' => $future ? $at : now()]);
        } else {
            $e->update(['status' => 'published', 'publish_at' => null, 'published_at' => $e->published_at ?? now()]);
        }
        self::changed($wasLive || $e->isLive() ? $e->label().($e->isLive() ? ' published' : ' moved to a later date') : null);

        return $e;
    }

    public static function unpublish(Episode $e): Episode
    {
        $wasLive = $e->isLive();
        $e->update(['status' => 'draft', 'publish_at' => null]);
        self::changed($wasLive ? $e->label().' unpublished' : null);

        return $e;
    }

    public static function remove(Episode $e): void
    {
        $wasLive = $e->isLive();
        EpisodeMedia::deleteFiles($e);
        $e->delete(); // views and redirects go with it (foreign keys)
        self::changed($wasLive ? $e->label().' deleted' : null);
    }

    /** Scheduled videos whose time has come (and whose video is there) go live. @return int how many */
    public static function publishDue(?CarbonInterface $now = null): int
    {
        $n = 0;
        $due = Episode::where('status', 'scheduled')->where('publish_at', '<=', $now ?? now())
            ->where(fn ($q) => $q->where('video_status', 'ready')->orWhereNotNull('youtube_url'))->get();
        foreach ($due as $e) {
            $n += Episode::whereKey($e->id)->where('status', 'scheduled')
                ->update(['status' => 'published', 'publish_at' => null, 'published_at' => $e->published_at ?? now()]);
        }
        if ($n) {
            self::changed($n === 1 ? $due->first()->label().' scheduled publish' : "{$n} scheduled videos published");
        }

        return $n;
    }

    /** EP01.mp4 / EP 1 / ep-01 / episode_12.png / 07.mp4 → 1 / 1 / 1 / 12 / 7 (null = no number). */
    public static function numberFromName(string $name): ?int
    {
        $base = (string) preg_replace('/\.[^.]+$/', '', basename($name));
        if (preg_match('/(?:^|[^a-z])(?:ep|episode)[\s._-]*0*(\d{1,4})(?!\d)/i', $base, $m) || preg_match('/^0*(\d{1,4})(?!\d)/', $base, $m)) {
            $n = (int) $m[1];

            return $n >= 1 && $n <= 9999 ? $n : null;
        }

        return null;
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Reading

    private static function ist(?CarbonInterface $t): ?string
    {
        return $t?->copy()->setTimezone(self::TZ)->toIso8601String();
    }

    /** @return array<string, mixed> the admin list's row */
    public static function adminRow(Episode $e): array
    {
        return [
            'id' => $e->id, 'video_type' => $e->type()->value, 'type_label' => $e->type()->label(),
            'episode_no' => $e->numbered() ? $e->episode_no : null, 'label' => $e->label(), 'slug' => $e->slugPart(),
            'title' => $e->title, 'description' => (string) $e->description, 'industry' => $e->industry, 'feature' => $e->feature,
            'instagram_url' => $e->instagram_url, 'youtube_url' => $e->youtube_url, 'facebook_url' => $e->facebook_url,
            'help_slug' => $e->help_slug, 'transcript' => (string) $e->transcript,
            'status' => $e->status, 'publish_at' => self::ist($e->publish_at), 'published_at' => self::ist($e->published_at),
            'show_on_home' => $e->show_on_home, 'video_status' => $e->video_status, 'video_error' => $e->video_error,
            'video_bytes' => $e->video_bytes, 'original_bytes' => $e->original_bytes, 'duration_sec' => $e->duration_sec,
            'video_url' => $e->videoUrl(), 'cover_url' => $e->coverUrl(), 'cover_auto' => $e->cover_auto, 'has_cover' => (bool) $e->cover_file,
            'views' => $e->views, 'ever_published' => (bool) $e->published_at, 'youtube_import' => (bool) $e->youtube_id,
        ];
    }

    /** @return array<string, mixed> one video for the website (public API) */
    public static function publicRow(Episode $e, bool $full = false): array
    {
        // What the website plays: our MP4 once uploaded, until then the YouTube video (an import has no MP4 yet; not an error)
        $url = $e->videoUrl();
        $ytId = $e->youtube_id ?: self::youtubeId($e->youtube_url);
        $source = $url ? 'mp4' : ($ytId ? 'youtube' : null);
        $row = [
            'id' => $e->id, 'type' => $e->type()->value, 'type_label' => $e->type()->label(), 'section' => $e->type()->section(),
            'episode_no' => $e->numbered() ? $e->episode_no : null, 'label' => $e->label(), 'slug' => $e->slugPart(),
            'title' => $e->title, 'description' => (string) $e->description, 'industry' => $e->industry, 'feature' => $e->feature,
            'video_source' => $source, 'video_url' => $url, 'youtube_id' => $ytId,
            'youtube_embed_url' => $source === 'youtube' ? 'https://www.youtube-nocookie.com/embed/'.$ytId : null,
            'cover_url' => $e->coverUrl(), 'duration_sec' => $e->duration_sec, 'bytes' => $e->video_bytes,
            'instagram_url' => $e->instagram_url, 'youtube_url' => $e->youtube_url, 'facebook_url' => $e->facebook_url,
            'docs_url' => $e->help_slug ? rtrim((string) config('app.url'), '/').'/docs/'.$e->help_slug : null,
            'show_on_home' => $e->show_on_home, 'views' => $e->views,
            'published_at' => $e->published_at?->toIso8601String(), 'updated_at' => $e->updated_at?->toIso8601String(),
        ];

        return $full ? [...$row, 'transcript' => (string) $e->transcript] : $row;
    }

    /** The live video at an address: [episode, null], [null, its current slug] (an old address) or [null, null]. @return array{0: ?Episode, 1: ?string} */
    public static function resolve(string $slugPart): array
    {
        if (preg_match('/^ep-(\d{1,4})-(.+)$/', $slugPart, $m)) {
            $e = Episode::visible()->where('video_type', VideoType::Episode->value)->where('episode_no', (int) $m[1])->first();
            if ($e && $e->slug === $m[2]) {
                return [$e, null];
            }
        }
        $e = Episode::visible()->where('video_type', '<>', VideoType::Episode->value)->where('slug', $slugPart)->first();
        if ($e) {
            return [$e, null];
        }
        $id = DB::table('episode_redirects')->where('from_slug', $slugPart)->value('episode_id');
        $to = $id ? Episode::visible()->find($id) : null;

        return [null, $to && $to->slugPart() !== $slugPart ? $to->slugPart() : null];
    }

    /** Old addresses of live videos → their current one. @return list<array{from: string, to: string}> */
    public static function redirects(): array
    {
        $live = Episode::visible()->get()->keyBy('id');
        $current = $live->map(fn (Episode $e) => $e->slugPart())->flip();

        return DB::table('episode_redirects')->orderBy('from_slug')->get()
            ->filter(fn ($r) => isset($live[$r->episode_id]) && ! isset($current[$r->from_slug]))
            ->map(fn ($r) => ['from' => $r->from_slug, 'to' => $live[$r->episode_id]->slugPart()])->values()->all();
    }

    /** One view per visitor per video per day. */
    public static function recordView(Episode $e, ?string $ip, ?string $ua): bool
    {
        if (! $e->isLive()) {
            return false;
        }
        $day = now()->toDateString();
        $visitor = substr(hash('sha256', config('app.key').'|'.$ip.'|'.$ua.'|'.$day), 0, 24);
        $new = DB::table('episode_views')->insertOrIgnore(['episode_id' => $e->id, 'day' => $day, 'visitor' => $visitor]) > 0;
        if ($new) {
            DB::table('episodes')->where('id', $e->id)->increment('views'); // not a content change: updated_at stays
        }

        return $new;
    }
}
