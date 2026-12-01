<?php

namespace App\Http\Controllers\App\Library;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\MediaFolder;
use App\Models\MessageTemplate;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Media library: folders, uploads within plan storage, private files. Any member may upload. */
class MediaController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $q = Media::query()->latest('id');
        $folder = $request->query('folder');
        $folder === 'none' ? $q->whereNull('folder_id') : ($folder ? $q->where('folder_id', (int) $folder) : null);
        $request->filled('kind') && in_array($request->query('kind'), array_keys(Media::KINDS), true) && $q->where('kind', $request->query('kind'));
        $request->filled('search') && $q->where('original_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('search')).'%');

        return Inertia::render('media/index', [
            'media' => $q->paginate(48)->withQueryString()->through(fn (Media $m) => $m->toCard()),
            'folders' => MediaFolder::withCount('media')->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['folder', 'kind', 'search']),
            'usage' => $this->usage($current),
            'limits' => collect(Media::KINDS)->map(fn ($r) => ['ext' => $r['ext'], 'max_mb' => (int) ($r['max'] / 1048576)]),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    /** JSON list for pickers (template builder, quick send). */
    public function picker(Request $request): JsonResponse
    {
        $q = Media::query()->latest('id');
        $request->filled('kind') && $q->whereIn('kind', explode(',', (string) $request->query('kind')));
        $request->filled('search') && $q->where('original_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('search')).'%');

        return response()->json(['data' => $q->limit(60)->get()->map->toCard()]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse|JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'max:102400'],
            'folder_id' => ['nullable', 'integer'],
        ]);
        $folderId = $request->filled('folder_id') ? MediaFolder::findOrFail($request->integer('folder_id'))->id : null;
        $usage = $this->usage($current);
        $room = $usage['limit_bytes'] === null ? PHP_INT_MAX : $usage['limit_bytes'] - $usage['used_bytes'];
        $created = [];

        foreach ($request->file('files') as $i => $file) {
            /** @var UploadedFile $file */
            $ext = strtolower($file->getClientOriginalExtension());
            $kind = Media::kindFor($ext);

            if (! $kind) {
                throw ValidationException::withMessages(["files.$i" => __(':name: this file type is not supported by WhatsApp.', ['name' => $file->getClientOriginalName()])]);
            }
            if ($file->getSize() > Media::KINDS[$kind]['max']) {
                throw ValidationException::withMessages(["files.$i" => __(':name is larger than :mb MB, the WhatsApp limit for this type.', ['name' => $file->getClientOriginalName(), 'mb' => Media::KINDS[$kind]['max'] / 1048576])]);
            }
            if ($file->getSize() > $room) {
                throw ValidationException::withMessages(["files.$i" => __('Not enough storage left on your plan. Delete files or upgrade.')]);
            }
            $mime = $file->getMimeType() ?: 'application/octet-stream';
            if ($kind === 'image' && ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw ValidationException::withMessages(["files.$i" => __(':name is not a valid image.', ['name' => $file->getClientOriginalName()])]);
            }

            $base = 'media/'.$current->id().'/'.Str::uuid();
            $path = $file->storeAs(dirname($base), basename($base).'.'.$ext, 'local');
            [$w, $h, $thumb] = $kind === 'image' ? $this->thumbnail($path, $base) : [null, null, null];

            $media = Media::create([
                'folder_id' => $folderId,
                'user_id' => $request->user()->id,
                'disk' => 'local',
                'path' => $path,
                'thumb_path' => $thumb,
                'original_name' => mb_substr(preg_replace('/[^\pL\pN.\- _()]/u', '_', $file->getClientOriginalName()), 0, 191),
                'mime' => $mime,
                'kind' => $kind,
                'size' => $file->getSize(),
                'width' => $w,
                'height' => $h,
            ]);
            $room -= $file->getSize();
            $created[] = $media;
            Audit::log('media.uploaded', $media, ['kind' => $kind, 'size' => $media->size]);
        }

        if ($request->wantsJson()) {
            return response()->json(['data' => collect($created)->map->toCard()]);
        }

        return back()->with('success', trans_choice(':count file uploaded.|:count files uploaded.', count($created), ['count' => count($created)]));
    }

    public function update(Request $request, int $media): RedirectResponse
    {
        $row = Media::findOrFail($media);
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:191'], 'folder_id' => ['sometimes', 'nullable', 'integer']]);

        if (array_key_exists('folder_id', $data)) {
            $data['folder_id'] = $data['folder_id'] ? MediaFolder::findOrFail($data['folder_id'])->id : null;
        }
        if (isset($data['name'])) {
            $data['original_name'] = $data['name'];
            unset($data['name']);
        }
        $row->update($data);

        return back();
    }

    public function destroy(CurrentWorkspace $current, int $media): RedirectResponse
    {
        $row = Media::findOrFail($media);
        $used = MessageTemplate::where('media_id', $row->id)->pluck('name');

        if ($used->isNotEmpty()) {
            return back()->withErrors(['media' => __('Used by template(s): :names. Change those templates first.', ['names' => $used->join(', ')])]);
        }

        $row->delete();
        Storage::disk($row->disk)->delete(array_filter([$row->path, $row->thumb_path]));
        Audit::log('media.deleted', $row, ['name' => $row->original_name]);

        return back()->with('success', __('File deleted.'));
    }

    /** Authenticated download/preview for members of the workspace. */
    public function file(Request $request, int $media): StreamedResponse
    {
        $row = Media::findOrFail($media);
        $path = $request->boolean('thumb') && $row->thumb_path ? $row->thumb_path : $row->path;
        abort_unless(Storage::disk($row->disk)->exists($path), 404);

        return Storage::disk($row->disk)->response($path, $row->original_name, [
            'Content-Type' => $path === $row->thumb_path ? 'image/jpeg' : $row->mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    /** Signed, expiring URL for the engine (no session). */
    public function engine(int $media): StreamedResponse
    {
        $row = Media::withoutGlobalScopes()->findOrFail($media);
        abort_unless(Storage::disk($row->disk)->exists($row->path), 404);

        return Storage::disk($row->disk)->response($row->path, $row->original_name, ['Content-Type' => $row->mime]);
    }

    public function storeFolder(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('media_folders', 'name')->where('workspace_id', $current->id())]]);
        MediaFolder::create($data);

        return back()->with('success', __('Folder created.'));
    }

    public function destroyFolder(CurrentWorkspace $current, int $folder): RedirectResponse
    {
        $this->authorize('update', $current->get());
        MediaFolder::findOrFail($folder)->delete(); // files move to "No folder"

        return redirect()->route('media.index')->with('success', __('Folder deleted. Its files are kept.'));
    }

    /** @return array{used_bytes: int, limit_bytes: int|null} */
    private function usage(CurrentWorkspace $current): array
    {
        $mb = $current->get()->planLimits()['max_storage_mb'] ?? null;

        return ['used_bytes' => (int) Media::sum('size'), 'limit_bytes' => $mb === null ? null : (int) $mb * 1048576];
    }

    /** @return array{0: int|null, 1: int|null, 2: string|null} width, height, thumb path */
    private function thumbnail(string $path, string $base): array
    {
        try {
            $full = Storage::disk('local')->path($path);
            [$w, $h] = getimagesize($full) ?: [null, null];
            $src = @imagecreatefromstring((string) file_get_contents($full));

            if (! $src || ! $w || ! $h) {
                return [$w, $h, null];
            }

            $scale = min(1, 480 / max($w, $h));
            $thumb = imagescale($src, max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale)));
            ob_start();
            imagejpeg($thumb, null, 78);
            Storage::disk('local')->put($base.'-thumb.jpg', (string) ob_get_clean());

            return [$w, $h, $base.'-thumb.jpg'];
        } catch (Throwable) {
            return [null, null, null];
        }
    }
}
