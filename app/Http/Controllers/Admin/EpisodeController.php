<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VideoType;
use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Support\Audit;
use App\Support\Episodes\ChunkedUpload;
use App\Support\Episodes\EpisodeMedia;
use App\Support\Episodes\Episodes;
use App\Support\Episodes\SiteRebuild;
use App\Support\Episodes\YoutubeImport;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Website → Episodes (super admins only): videos for the landing site. The page calls these actions as JSON
 * (save, then upload the video in chunks, then publish) and reloads its props. Every change goes to the audit log.
 */
class EpisodeController extends Controller
{
    public function index(): Response
    {
        $youtube = (string) Settings::get('general.social_youtube');

        return Inertia::render('admin/episodes', [
            'episodes' => Episode::listOrder()->get()->map(fn (Episode $e) => Episodes::adminRow($e)),
            'nextNo' => Episodes::nextNumber(),
            'types' => VideoType::options(),
            'tags' => Episodes::tags(),
            'guides' => Episodes::helpGuides(),
            'rebuild' => SiteRebuild::status(),
            'storageBytes' => EpisodeMedia::storageBytes(),
            'playlist' => YoutubeImport::playlistId($youtube) ? $youtube : '',
            'docsBase' => rtrim((string) config('app.url'), '/').'/docs/',
            'maxVideoMb' => EpisodeMedia::MAX_VIDEO / 1048576,
            'chunkBytes' => ChunkedUpload::CHUNK,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $e = Episodes::create($request->all(), $request->user());
        Audit::log('admin.episode_created', $e, ['episode' => $this->tag($e)]);

        return $this->row($e);
    }

    public function update(Request $request, Episode $episode): JsonResponse
    {
        Episodes::update($episode, $request->all());
        Audit::log('admin.episode_updated', $episode, ['episode' => $this->tag($episode)]);

        return $this->row($episode);
    }

    /** when: now | schedule (at = IST date-time) | draft */
    public function publish(Request $request, Episode $episode): JsonResponse
    {
        $data = $request->validate(['when' => ['required', 'in:now,schedule,draft'], 'at' => ['nullable', 'required_if:when,schedule', 'string', 'max:40']]);
        if ($data['when'] === 'draft') {
            if ($episode->status !== 'draft') {
                Episodes::unpublish($episode);
                Audit::log('admin.episode_unpublished', $episode, ['episode' => $this->tag($episode)]);
            }

            return $this->row($episode);
        }
        $at = $data['when'] === 'schedule' ? Episodes::fromIst($data['at']) : null;
        if ($at && $at->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['at' => __('Pick a time in the future.')]);
        }
        Episodes::publish($episode, $at);
        Audit::log($episode->status === 'scheduled' ? 'admin.episode_scheduled' : 'admin.episode_published', $episode, ['episode' => $this->tag($episode), 'at' => $episode->publish_at?->toIso8601String()]);

        return $this->row($episode);
    }

    public function unpublish(Episode $episode): JsonResponse
    {
        Episodes::unpublish($episode);
        Audit::log('admin.episode_unpublished', $episode, ['episode' => $this->tag($episode)]);

        return $this->row($episode);
    }

    public function destroy(Episode $episode): JsonResponse
    {
        Audit::log('admin.episode_deleted', $episode, ['episode' => $this->tag($episode)]);
        Episodes::remove($episode);

        return response()->json(['ok' => true]);
    }

    public function retryVideo(Episode $episode): JsonResponse
    {
        return $this->row(EpisodeMedia::retry($episode));
    }

    public function removeCover(Episode $episode): JsonResponse
    {
        EpisodeMedia::removeCover($episode);
        Audit::log('admin.episode_cover_removed', $episode, ['episode' => $this->tag($episode)]);

        return $this->row($episode);
    }

    /** One chunk of a video or cover for this episode; the last chunk attaches the file. */
    public function upload(Request $request, Episode $episode, string $kind): JsonResponse
    {
        abort_unless(in_array($kind, ['video', 'cover'], true), 404);
        $path = $this->chunk($request, $kind === 'video' ? EpisodeMedia::MAX_VIDEO : EpisodeMedia::MAX_COVER);
        if ($path === null) {
            return response()->json(['done' => false]);
        }
        $kind === 'video' ? EpisodeMedia::attachVideo($episode, $path) : EpisodeMedia::attachCover($episode, $path);
        Audit::log('admin.episode_'.$kind.'_uploaded', $episode, ['episode' => $this->tag($episode), 'file' => mb_substr((string) $request->input('name'), 0, 120)]);

        return response()->json(['done' => true, 'episode' => Episodes::adminRow($episode->fresh())]);
    }

    /** Bulk upload, one file per call (chunked): the episode number comes from the page's preview; a new number becomes a Draft. */
    public function bulkUpload(Request $request): JsonResponse
    {
        $data = $request->validate(['episode_no' => ['required', 'integer', 'min:1', 'max:9999'], 'kind' => ['required', 'in:video,cover'], 'name' => ['required', 'string', 'max:255']]);
        $path = $this->chunk($request, $data['kind'] === 'video' ? EpisodeMedia::MAX_VIDEO : EpisodeMedia::MAX_COVER);
        if ($path === null) {
            return response()->json(['done' => false]);
        }
        $e = Episode::where('video_type', VideoType::Episode->value)->where('episode_no', $data['episode_no'])->first();
        $created = false;
        if (! $e) {
            $e = Episodes::create(['video_type' => VideoType::Episode->value, 'episode_no' => $data['episode_no'], 'title' => ''], $request->user());
            $created = true;
        }
        $data['kind'] === 'video' ? EpisodeMedia::attachVideo($e, $path) : EpisodeMedia::attachCover($e, $path);
        Audit::log('admin.episode_bulk_file', $e, ['episode' => $this->tag($e), 'file' => mb_substr($data['name'], 0, 120), 'created' => $created]);

        return response()->json(['done' => true, 'created' => $created, 'episode' => Episodes::adminRow($e->fresh())]);
    }

    /** The quick-edit grid: Instagram / YouTube / Facebook links, industry, feature for many videos. Rows that fail are reported, the rest saved. */
    public function grid(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array', 'max:500'], 'rows.*' => ['array'], 'rows.*.id' => ['required', 'integer']]);
        $rows = (array) $request->input('rows');
        $saved = 0;
        $errors = [];
        foreach ($rows as $row) {
            $e = Episode::find($row['id']);
            if (! $e) {
                continue;
            }
            $in = array_intersect_key($row, array_flip(['instagram_url', 'youtube_url', 'facebook_url', 'industry', 'feature']));
            try {
                Episodes::update($e, $in);
                $saved++;
            } catch (ValidationException $ex) {
                $errors[$e->id] = collect($ex->errors())->flatten()->first();
            }
        }
        if ($saved) {
            Audit::log('admin.episodes_grid_saved', null, ['rows' => $saved]);
        }

        return response()->json(['saved' => $saved, 'errors' => (object) $errors], $errors ? 422 : 200);
    }

    public function renumber(Request $request): JsonResponse
    {
        $changed = Episodes::renumber((array) $request->input('order', []));
        if ($changed) {
            Audit::log('admin.episodes_renumbered', null, ['changes' => array_map(fn ($c) => 'EP '.Episode::pad($c['from']).' → EP '.Episode::pad($c['to']), $changed)]);
        }

        return response()->json(['changed' => $changed]);
    }

    public function tags(Request $request, string $kind): JsonResponse
    {
        $tags = Episodes::saveTags($kind, (array) $request->input('names', []));
        Audit::log('admin.episode_tags_saved', null, ['kind' => $kind, 'count' => count($tags[$kind])]);

        return response()->json(['tags' => $tags]);
    }

    public function rebuild(): JsonResponse
    {
        $r = SiteRebuild::now('Rebuild asked in admin');
        Audit::log('admin.episodes_site_rebuild', null, ['result' => $r]);

        return response()->json(['result' => $r, 'rebuild' => SiteRebuild::status()]);
    }

    public function importYoutube(Request $request): JsonResponse
    {
        $data = $request->validate(['playlist' => ['required', 'string', 'max:300']]);
        $r = YoutubeImport::run($data['playlist'], $request->user());
        Audit::log('admin.episodes_youtube_import', null, ['found' => $r['found'], 'imported' => array_column($r['imported'], 'episode_no'), 'skipped' => $r['skipped']]);

        return response()->json($r);
    }

    private function chunk(Request $request, int $max): ?string
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:40'], 'index' => ['required', 'integer', 'min:0'], 'total' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'max:'.(int) (ChunkedUpload::CHUNK / 1024 + 1)],
        ]);

        return ChunkedUpload::receive($data['upload_id'], (int) $data['index'], (int) $data['total'], $request->file('file'), $max);
    }

    private function row(Episode $e): JsonResponse
    {
        return response()->json(['episode' => Episodes::adminRow($e->fresh() ?? $e)]);
    }

    private function tag(Episode $e): string
    {
        return $e->label().($e->title !== '' ? ' · '.$e->title : '');
    }
}
