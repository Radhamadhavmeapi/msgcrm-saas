<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GalleryItem;
use App\Support\Audit;
use App\Support\Gallery\GalleryCatalog;
use App\Support\Gallery\GallerySync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin -> Gallery: the template and flow gallery every workspace sees. */
class GalleryController extends Controller
{
    public function index(Request $request): Response
    {
        $kind = $request->query('kind') === 'flow' ? 'flow' : 'template';

        return Inertia::render('admin/gallery', [
            'kind' => $kind,
            'items' => GalleryItem::where('kind', $kind)->orderBy('industry')->orderBy('sort')->orderBy('id')->get()->map(fn (GalleryItem $i) => [
                ...$i->toCard(false),
                'content' => $kind === 'template' ? $i->content : null,
            ]),
            'counts' => GalleryItem::selectRaw('kind, count(*) as c')->groupBy('kind')->pluck('c', 'kind'),
            'industries' => GalleryCatalog::INDUSTRIES,
            'categories' => GalleryCatalog::CATEGORIES,
            'languages' => GalleryCatalog::LANGS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $item = GalleryItem::create([...$data, 'kind' => 'template', 'slug' => 'custom-'.Str::lower(Str::random(10)), 'is_builtin' => false]);
        Audit::log('admin.gallery_created', null, ['slug' => $item->slug, 'title' => $item->title]);
        $this->toast(__('Gallery template added.'));

        return back();
    }

    public function update(Request $request, GalleryItem $item): RedirectResponse
    {
        if ($request->has('is_active') && count($request->all()) === 1) {
            $item->update(['is_active' => $request->boolean('is_active')]); // quick show / hide
        } else {
            $item->update($this->validated($request, $item));
        }
        Audit::log('admin.gallery_updated', null, ['slug' => $item->slug, 'active' => $item->is_active]);
        $this->toast(__('Gallery updated.'));

        return back();
    }

    public function destroy(GalleryItem $item): RedirectResponse
    {
        if ($item->is_builtin) {
            throw ValidationException::withMessages(['item' => __('Built-in items can be hidden, not deleted.')]);
        }
        $item->delete();
        Audit::log('admin.gallery_deleted', null, ['slug' => $item->slug, 'title' => $item->title]);
        $this->toast(__('Gallery template deleted.'));

        return back();
    }

    public function sync(): RedirectResponse
    {
        $n = GallerySync::run();
        Audit::log('admin.gallery_synced', null, ['added' => $n]);
        $this->toast(trans_choice(':count new built-in item added.|:count new built-in items added.', $n, ['count' => $n]));

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?GalleryItem $item): array
    {
        $flow = $item?->kind === 'flow';
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'industry' => ['required', Rule::in(array_keys(GalleryCatalog::INDUSTRIES))],
            'category' => ['required', Rule::in(array_keys(GalleryCatalog::CATEGORIES))],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            ...($flow ? [] : [
                'format' => ['required', Rule::in(['message', 'media', 'poll'])],
                'media_type' => ['nullable', 'required_if:format,media', Rule::in(['image', 'video', 'document'])],
                'content' => ['required', 'array'],
                'content.en' => ['required', 'array'],
                'content.*.body' => ['nullable', 'string', 'max:1024'],
                'content.*.question' => ['nullable', 'string', 'max:255'],
                'content.*.options' => ['nullable', 'array', 'max:12'],
                'content.*.options.*' => ['nullable', 'string', 'max:100'],
            ]),
        ]);
        $out = [...collect($data)->except('content')->all(), 'sort' => $data['sort'] ?? 0, 'is_active' => $request->boolean('is_active', true)];
        if ($flow) {
            return $out;
        }

        $content = [];
        foreach (array_keys(GalleryCatalog::LANGS) as $lang) {
            $c = $data['content'][$lang] ?? null;
            if (! $c) {
                continue;
            }
            if ($data['format'] === 'poll') {
                $options = array_values(array_filter(array_map('trim', $c['options'] ?? []), 'strlen'));
                if (blank($c['question'] ?? null) || count($options) < 2) {
                    if ($lang === 'en') {
                        throw ValidationException::withMessages(['content.en.question' => __('A poll needs a question and at least 2 options.')]);
                    }

                    continue;
                }
                $content[$lang] = ['body' => null, 'payload' => ['question' => trim($c['question']), 'options' => $options, 'selectable' => 1]];
            } elseif (filled($c['body'] ?? null)) {
                $content[$lang] = ['body' => trim($c['body'])];
            } elseif ($lang === 'en') {
                throw ValidationException::withMessages(['content.en.body' => __('Write the English text.')]);
            }
        }
        preg_match_all('/\{\{\s*([\w.]+)/', json_encode($content, JSON_UNESCAPED_UNICODE) ?: '', $m);

        return [
            ...$out,
            'type' => $data['format'] === 'poll' ? 'poll' : ($data['format'] === 'media' ? $data['media_type'] : 'text'),
            'media_type' => $data['format'] === 'media' ? $data['media_type'] : null,
            'content' => $content,
            'variables' => array_values(array_unique($m[1])),
        ];
    }
}
