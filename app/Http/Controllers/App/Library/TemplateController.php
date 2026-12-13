<?php

namespace App\Http\Controllers\App\Library;

use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\MessageTemplate;
use App\Support\Audit;
use App\Support\Gallery\GalleryCatalog;
use App\Support\Messaging\Interactive;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Message templates. Any member can create and edit; deleting needs owner/admin. */
class TemplateController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $q = MessageTemplate::with('media')->latest('updated_at');
        $request->filled('type') && in_array($request->query('type'), MessageTemplate::TYPES, true) && $q->where('type', $request->query('type'));
        $request->filled('search') && $q->where(fn ($w) => $w->where('name', 'like', '%'.$request->query('search').'%')->orWhere('body', 'like', '%'.$request->query('search').'%'));

        return Inertia::render('templates/index', [
            'templates' => $q->paginate(24)->withQueryString()->through(fn (MessageTemplate $t) => $t->toCard()),
            'filters' => $request->only(['type', 'search']),
            'counts' => MessageTemplate::selectRaw('type, count(*) as c')->groupBy('type')->pluck('c', 'type'),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function create(Request $request): Response
    {
        $type = in_array($request->query('type'), MessageTemplate::TYPES, true) ? $request->query('type') : 'text';

        // From the gallery (media templates): open the editor prefilled; saving creates the copy.
        $item = $request->integer('gallery') ? GalleryItem::where('kind', 'template')->where('is_active', true)->find($request->integer('gallery')) : null;
        if ($item) {
            $lang = in_array($request->query('lang'), $item->languages(), true) ? (string) $request->query('lang') : 'en';
            $c = $item->in($lang);

            return $this->editor(null, $item->type, [
                'name' => mb_substr(__($item->title).($lang === 'en' ? '' : ' ('.GalleryCatalog::LANGS[$lang].')'), 0, 120),
                'type' => $item->type, 'body' => $c['body'] ?? null, 'payload' => (object) ($c['payload'] ?? []), 'media' => null, 'media_type' => $item->media_type,
            ]);
        }

        return $this->editor(null, $type);
    }

    public function edit(int $template): Response
    {
        $row = MessageTemplate::with('media')->findOrFail($template);

        return $this->editor($row, $row->type);
    }

    public function store(Request $request): RedirectResponse
    {
        $template = MessageTemplate::create([...$this->validated($request), 'created_by' => $request->user()->id]);
        Audit::log('template.created', $template, ['type' => $template->type]);

        return redirect()->route('templates.index')->with('success', __('Template saved.'));
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        $row = MessageTemplate::findOrFail($template);
        $row->update($this->validated($request));
        Audit::log('template.updated', $row);

        return redirect()->route('templates.index')->with('success', __('Template saved.'));
    }

    public function duplicate(int $template): RedirectResponse
    {
        $row = MessageTemplate::findOrFail($template);
        $copy = $row->replicate(['created_at', 'updated_at']);
        $copy->name = mb_substr(__(':name (copy)', ['name' => $row->name]), 0, 120);
        $copy->save();
        Audit::log('template.created', $copy, ['copied_from' => $row->id]);

        return redirect()->route('templates.edit', $copy->id)->with('success', __('Template duplicated.'));
    }

    public function destroy(CurrentWorkspace $current, int $template): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = MessageTemplate::findOrFail($template);
        $row->delete();
        Audit::log('template.deleted', $row, ['name' => $row->name]);

        return back()->with('success', __('Template deleted.'));
    }

    /** @param array<string, mixed>|null $prefill */
    private function editor(?MessageTemplate $row, string $type, ?array $prefill = null): Response
    {
        return Inertia::render('templates/edit', [
            'prefill' => $prefill,
            'template' => $row?->toCard(),
            'type' => $type,
            'types' => MessageTemplate::TYPES,
            'fields' => CustomField::orderBy('sort')->get(['key', 'label']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(MessageTemplate::TYPES)],
            'body' => ['nullable', 'string', 'max:4096'],
            'media_id' => ['nullable', 'integer'],
            'payload' => ['nullable', 'array'],
        ]);
        $type = $data['type'];
        $p = $data['payload'] ?? [];

        if (($type === 'text' || in_array($type, Interactive::TYPES, true)) && blank($data['body'] ?? null)) {
            throw ValidationException::withMessages(['body' => __('Write the message text.')]);
        }

        if (in_array($type, MessageTemplate::MEDIA_TYPES, true)) {
            $media = isset($data['media_id']) ? Media::find($data['media_id']) : null;
            if (! $media || $media->kind !== $type) {
                throw ValidationException::withMessages(['media_id' => __('Choose a :type from your media library.', ['type' => __($type)])]);
            }
            if ($type === 'audio') {
                $data['body'] = null; // WhatsApp audio has no caption
            } elseif (mb_strlen((string) ($data['body'] ?? '')) > 1024) {
                throw ValidationException::withMessages(['body' => __('Captions can be up to 1024 characters.')]);
            }
        } elseif (in_array($type, Interactive::TYPES, true) && ! empty($data['media_id'])) {
            // Buttons / list / CTA: optional attachment, sent just before the menu (image, video or document).
            $media = Media::find($data['media_id']);
            if (! $media || ! in_array($media->kind, Interactive::ATTACHMENT_KINDS, true)) {
                throw ValidationException::withMessages(['media_id' => __('Attach an image, video or document from your media library.')]);
            }
        } else {
            $data['media_id'] = null;
        }

        $data['payload'] = match ($type) {
            'location' => $this->check($p, ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180'], 'name' => ['nullable', 'string', 'max:200'], 'address' => ['nullable', 'string', 'max:300']]),
            'contact' => $this->check($p, ['name' => ['required', 'string', 'max:100'], 'phone' => ['required', 'string', 'regex:/^\+?[\d\s\-()]{8,20}$/']]),
            'poll' => $this->check($p, ['question' => ['required', 'string', 'max:255'], 'options' => ['required', 'array', 'min:2', 'max:12'], 'options.*' => ['required', 'string', 'max:100', 'distinct'], 'selectable' => ['required', 'integer', 'min:0']]),
            'buttons', 'cta', 'list' => Interactive::normalise($type, $this->check($p, Interactive::rules($type))),
            default => null,
        };

        if ($type === 'list' && Interactive::rowCount($data['payload']) > 10) {
            throw ValidationException::withMessages(['payload.sections' => __('A list can have at most 10 rows in total.')]);
        }
        if (in_array($type, Interactive::TYPES, true) && mb_strlen((string) $data['body']) > 1024) {
            throw ValidationException::withMessages(['body' => __('Interactive messages can be up to 1024 characters.')]);
        }

        if ($type === 'poll') {
            $data['payload']['selectable'] = min((int) $data['payload']['selectable'], count($data['payload']['options']));
            $data['body'] = null;
        }
        if (in_array($type, ['location', 'contact'], true)) {
            $data['body'] = null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function check(array $payload, array $rules): array
    {
        $v = validator($payload, $rules);

        if ($v->fails()) {
            throw ValidationException::withMessages(collect($v->errors()->messages())->mapWithKeys(fn ($m, $k) => ["payload.$k" => $m])->all());
        }

        return $v->validated();
    }
}
