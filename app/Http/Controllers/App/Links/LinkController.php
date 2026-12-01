<?php

namespace App\Http\Controllers\App\Links;

use App\Http\Controllers\Controller;
use App\Models\ChatForm;
use App\Models\ChatLink;
use App\Models\ChatWidget;
use App\Models\CustomField;
use App\Models\LinkClick;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Manage click-to-chat links, QR codes, website widgets and chat forms. Owners/admins edit. */
class LinkController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current, string $tab = 'links'): Response
    {
        abort_unless(in_array($tab, ['links', 'qr', 'widgets', 'forms'], true), 404);
        $links = ChatLink::latest('id')->get();
        $since = now()->subDays(30);
        $stats = LinkClick::whereIn('chat_link_id', $links->pluck('id'))->where('created_at', '>=', $since)->where('device', '!=', 'bot');

        return Inertia::render('links/index', [
            'tab' => $tab,
            'links' => $links->map(fn (ChatLink $l) => [...$l->only(['id', 'slug', 'name', 'phone', 'message', 'clicks', 'is_active']), 'url' => $l->publicUrl(), 'wa_url' => $l->waUrl()]),
            'analytics' => [
                'daily' => (clone $stats)->selectRaw('date(created_at) as d, count(*) as c')->groupBy('d')->orderBy('d')->pluck('c', 'd'),
                'devices' => (clone $stats)->selectRaw('device, count(*) as c')->groupBy('device')->pluck('c', 'device'),
                'countries' => (clone $stats)->whereNotNull('country')->selectRaw('country, count(*) as c')->groupBy('country')->orderByDesc('c')->limit(8)->pluck('c', 'country'),
                'referrers' => (clone $stats)->whereNotNull('referrer')->selectRaw('referrer, count(*) as c')->groupBy('referrer')->orderByDesc('c')->limit(8)->pluck('c', 'referrer'),
                'sources' => (clone $stats)->selectRaw('source, count(*) as c')->groupBy('source')->pluck('c', 'source'),
            ],
            'widgets' => ChatWidget::with('link')->latest('id')->get()->map(fn (ChatWidget $w) => [
                'id' => $w->id, 'key' => $w->key, 'name' => $w->name, 'chat_link_id' => $w->chat_link_id, 'settings' => [...ChatWidget::DEFAULTS, ...$w->settings],
                'snippet' => '<script src="'.url('/w/'.$w->key.'.js').'" async></script>',
            ]),
            'forms' => ChatForm::latest('id')->get()->map(fn (ChatForm $f) => [...$f->only(['id', 'slug', 'name', 'fields', 'settings', 'submissions', 'is_active']), 'url' => url('/f/'.$f->slug)]),
            'numbers' => WaNumber::whereNotNull('phone')->get(['id', 'name', 'phone']),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
            'fields' => CustomField::orderBy('sort')->get(['key', 'label', 'type']),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function saveLink(Request $request, CurrentWorkspace $current, ?int $link = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = $link ? ChatLink::findOrFail($link) : new ChatLink;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:1000'],
            'slug' => ['nullable', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('chat_links', 'slug')->ignore($row->id)],
            'is_active' => ['boolean'],
        ]);
        $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => __('Enter a valid phone number with country code, e.g. +91 98765 43210.')]);
        $data['slug'] = $data['slug'] ?? ($row->slug ?: $this->uniqueSlug($data['name']));

        $row->fill($data)->save();
        Audit::log($link ? 'link.updated' : 'link.created', $row, ['slug' => $row->slug]);

        return back()->with('success', __('Link saved.'));
    }

    public function destroyLink(CurrentWorkspace $current, int $link): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = ChatLink::findOrFail($link);
        $row->delete();
        Audit::log('link.deleted', $row, ['slug' => $row->slug]);

        return back()->with('success', __('Link deleted.'));
    }

    public function saveWidget(Request $request, CurrentWorkspace $current, ?int $widget = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'chat_link_id' => ['required', 'integer'],
            'settings.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'settings.position' => ['required', Rule::in(['left', 'right'])],
            'settings.greeting' => ['nullable', 'string', 'max:200'],
            'settings.button_text' => ['nullable', 'string', 'max:40'],
            'settings.agent_name' => ['nullable', 'string', 'max:60'],
            'settings.show_mobile' => ['boolean'],
            'settings.delay' => ['integer', 'between:0,60'],
        ]);
        $data['chat_link_id'] = ChatLink::findOrFail($data['chat_link_id'])->id;

        $row = $widget ? ChatWidget::findOrFail($widget) : new ChatWidget(['key' => Str::lower(Str::random(20))]);
        $row->fill($data)->save();
        Audit::log($widget ? 'widget.updated' : 'widget.created', $row);

        return back()->with('success', __('Widget saved.'));
    }

    public function destroyWidget(CurrentWorkspace $current, int $widget): RedirectResponse
    {
        $this->authorize('update', $current->get());
        ChatWidget::findOrFail($widget)->delete();

        return back()->with('success', __('Widget deleted.'));
    }

    public function saveForm(Request $request, CurrentWorkspace $current, ?int $form = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = $form ? ChatForm::findOrFail($form) : new ChatForm;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('chat_forms', 'slug')->ignore($row->id)],
            'fields' => ['required', 'array', 'min:1', 'max:12'],
            'fields.*.key' => ['required', 'string', 'max:60', 'regex:/^(name|email|company|message|custom\.[a-z0-9_]+)$/', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:80'],
            'fields.*.required' => ['boolean'],
            'settings.title' => ['required', 'string', 'max:120'],
            'settings.description' => ['nullable', 'string', 'max:500'],
            'settings.button' => ['nullable', 'string', 'max:40'],
            'settings.phone' => ['required', 'string', 'max:30'],
            'settings.message' => ['nullable', 'string', 'max:1000'],
            'settings.tag_id' => ['nullable', 'integer'],
            'settings.consent_text' => ['nullable', 'string', 'max:300'],
            'is_active' => ['boolean'],
        ]);
        $data['settings']['phone'] = Phone::normalize($data['settings']['phone']) ?? throw ValidationException::withMessages(['settings.phone' => __('Enter a valid phone number with country code, e.g. +91 98765 43210.')]);
        $data['settings']['tag_id'] = ! empty($data['settings']['tag_id']) ? Tag::findOrFail($data['settings']['tag_id'])->id : null;
        $data['slug'] = $data['slug'] ?? ($row->slug ?: $this->uniqueSlug($data['name'], 'chat_forms'));
        $data['fields'] = array_values(array_map(fn ($f) => ['key' => $f['key'], 'label' => $f['label'], 'required' => (bool) ($f['required'] ?? false)], $data['fields']));

        $row->fill($data)->save();
        Audit::log($form ? 'form.updated' : 'form.created', $row, ['slug' => $row->slug]);

        return back()->with('success', __('Form saved.'));
    }

    public function destroyForm(CurrentWorkspace $current, int $form): RedirectResponse
    {
        $this->authorize('update', $current->get());
        ChatForm::findOrFail($form)->delete();

        return back()->with('success', __('Form deleted.'));
    }

    private function uniqueSlug(string $name, string $table = 'chat_links'): string
    {
        $base = Str::limit(Str::slug($name), 30, '') ?: 'chat';

        do {
            $slug = $base.'-'.Str::lower(Str::random(4));
        } while (DB::table($table)->where('slug', $slug)->exists());

        return $slug;
    }
}
