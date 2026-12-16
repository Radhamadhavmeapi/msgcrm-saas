<?php

namespace App\Support\Episodes;

use App\Enums\VideoType;
use App\Models\Episode;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;

/**
 * "Import from YouTube playlist": reads the playlist's public feed (youtube.com/feeds/videos.xml?playlist_id=…, no API
 * key) and creates one Draft Episode per video that is not here yet (matched by YouTube video id, also in a typed
 * YouTube link): title, description, YouTube link, its YouTube date and thumbnail. New ones get the next free episode
 * numbers in date order (oldest first). YouTube's feed lists the newest 15 videos of a playlist at most, and it answers
 * 503 to some servers: then the public playlist page (its ytInitialData) and each video's page are read instead.
 */
class YoutubeImport
{
    /** A playlist id from an id or any address with list= / playlist_id=. */
    public static function playlistId(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/(?:[?&](?:list|playlist_id)=)([A-Za-z0-9_-]{10,64})/', $input, $m)) {
            return $m[1];
        }

        return preg_match('/^[A-Za-z0-9_-]{10,64}$/', $input) ? $input : null;
    }

    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

    /** @return list<array{id: string, title: string, description: string, published: Carbon, thumbnail: ?string}> oldest first */
    public static function fetch(string $playlistId): array
    {
        $r = Http::timeout(20)->accept('application/atom+xml, application/xml')->get('https://www.youtube.com/feeds/videos.xml', ['playlist_id' => $playlistId]);
        $prev = libxml_use_internal_errors(true);
        $xml = $r->successful() ? simplexml_load_string($r->body(), SimpleXMLElement::class, LIBXML_NONET) : false;
        libxml_use_internal_errors($prev);
        $out = $xml ? self::fromFeed($xml) : self::fromPages($playlistId);
        usort($out, fn ($a, $b) => [$a['published'], $a['id']] <=> [$b['published'], $b['id']]);

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function fromFeed(SimpleXMLElement $xml): array
    {
        $out = [];
        foreach ($xml->entry as $entry) {
            $yt = $entry->children('http://www.youtube.com/xml/schemas/2015');
            $media = $entry->children('http://search.yahoo.com/mrss/')->group;
            $id = (string) $yt->videoId;
            if (! preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                continue;
            }
            $thumb = $media ? (string) ($media->thumbnail?->attributes()['url'] ?? '') : '';
            $out[] = [
                'id' => $id,
                'title' => trim((string) $entry->title),
                'description' => trim($media ? (string) $media->description : ''),
                'published' => Carbon::parse((string) $entry->published)->utc(),
                'thumbnail' => str_starts_with($thumb, 'https://') ? $thumb : null,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> the playlist page's videos, each completed from its own page */
    private static function fromPages(string $playlistId): array
    {
        $page = self::page('https://www.youtube.com/playlist?list='.$playlistId);
        $data = $page !== null && preg_match('/var ytInitialData = (\{.*?\});<\/script>/s', $page, $m) ? json_decode($m[1], true) : null;
        if (! is_array($data)) {
            throw ValidationException::withMessages(['playlist' => __('YouTube did not return the playlist. Check that it is public.')]);
        }
        $items = [];
        $walk = function ($node) use (&$walk, &$items) {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['playlistVideoRenderer']['videoId'])) {
                $v = $node['playlistVideoRenderer'];
                $items[$v['videoId']] ??= ['title' => $v['title']['runs'][0]['text'] ?? '', 'thumbnail' => null];
            }
            if (isset($node['shortsLockupViewModel'])) {
                $ep = $node['shortsLockupViewModel']['onTap']['innertubeCommand']['reelWatchEndpoint'] ?? [];
                if (isset($ep['videoId'])) {
                    $items[$ep['videoId']] ??= ['title' => '', 'thumbnail' => $ep['thumbnail']['thumbnails'][0]['url'] ?? null];
                }
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($data);
        $out = [];
        foreach (array_slice($items, 0, 200, true) as $id => $item) {
            if (! preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $id)) {
                continue;
            }
            $html = self::page('https://www.youtube.com/watch?v='.$id) ?? '';
            preg_match('/<meta name="title" content="([^"]*)"/', $html, $t);
            preg_match('/"publishDate":"([^"]+)"/', $html, $d);
            preg_match('/"shortDescription":("(?:[^"\\\\]|\\\\.)*")/', $html, $desc);
            $thumb = $item['thumbnail'] && str_starts_with($item['thumbnail'], 'https://') ? $item['thumbnail'] : 'https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg';
            $out[] = [
                'id' => (string) $id,
                'title' => trim(html_entity_decode($t[1] ?? $item['title'], ENT_QUOTES | ENT_HTML5)),
                'description' => trim((string) (isset($desc[1]) ? json_decode($desc[1]) : '')),
                'published' => isset($d[1]) ? Carbon::parse($d[1])->utc() : now()->utc(),
                'thumbnail' => strtok($thumb, '?') ?: $thumb,
            ];
        }

        return $out;
    }

    private static function page(string $url): ?string
    {
        $r = Http::timeout(20)->withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'en-US,en;q=0.8'])->get($url);

        return $r->successful() ? $r->body() : null;
    }

    /** @return array{found: int, imported: list<array{id: int, episode_no: int, title: string}>, skipped: int} */
    public static function run(string $playlist, ?User $by): array
    {
        $pid = self::playlistId($playlist);
        if (! $pid) {
            throw ValidationException::withMessages(['playlist' => __('Paste a YouTube playlist link or its id.')]);
        }
        $videos = self::fetch($pid);
        $known = Episode::whereNotNull('youtube_id')->pluck('youtube_id')
            ->merge(Episode::whereNotNull('youtube_url')->pluck('youtube_url')->map(fn ($u) => Episodes::youtubeId($u))->filter())
            ->flip();
        $imported = [];
        DB::transaction(function () use ($videos, $known, $by, &$imported) {
            $no = Episodes::nextNumber();
            foreach ($videos as $v) {
                if (isset($known[$v['id']])) {
                    continue;
                }
                $title = Str::limit($v['title'] !== '' ? $v['title'] : 'Episode '.$no, 160, '');
                $e = Episode::create([
                    'video_type' => VideoType::Episode->value, 'episode_no' => $no, 'title' => $title,
                    'slug' => Episodes::slugify($title), 'description' => Str::limit($v['description'], 5000, '') ?: null,
                    'youtube_url' => 'https://www.youtube.com/watch?v='.$v['id'], 'youtube_id' => $v['id'],
                    'youtube_published_at' => $v['published'], 'thumbnail_url' => $v['thumbnail'],
                    'status' => 'draft', 'show_on_home' => true, 'created_by' => $by?->id,
                ]);
                $imported[] = ['id' => $e->id, 'episode_no' => $no, 'title' => $title];
                $no++;
            }
        });
        if ($imported) {
            Episodes::changed();
        }

        return ['found' => count($videos), 'imported' => $imported, 'skipped' => count($videos) - count($imported)];
    }
}
