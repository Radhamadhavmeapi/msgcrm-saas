<?php

namespace App\Http\Controllers\App\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\LifecycleStage;
use App\Models\Tag;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Custom fields, tags and lifecycle stages. Viewing is open to members; changes need owner/admin. */
class ContactSettingsController extends Controller
{
    public function show(Request $request, CurrentWorkspace $current, string $tab = 'fields'): Response
    {
        abort_unless(in_array($tab, ['fields', 'tags', 'stages'], true), 404);

        return Inertia::render('contacts/settings', [
            'tab' => $tab,
            'fields' => CustomField::orderBy('sort')->orderBy('id')->get(['id', 'key', 'label', 'type', 'options']),
            'tags' => Tag::withCount('contacts')->orderBy('name')->get(['id', 'name', 'color']),
            'stages' => LifecycleStage::ordered()->map(fn (LifecycleStage $s) => [...$s->only(['id', 'name', 'color']), 'contacts' => Contact::where('lifecycle_stage_id', $s->id)->count()]),
            'types' => CustomField::TYPES,
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function storeField(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $this->fieldData($request);
        $data['key'] = Str::limit(Str::snake(Str::ascii($data['label'])), 40, '') ?: 'field';
        $base = $data['key'];
        for ($i = 2; CustomField::where('key', $data['key'])->exists(); $i++) {
            $data['key'] = $base.'_'.$i;
        }
        $field = CustomField::create($data + ['sort' => (int) CustomField::max('sort') + 1]);
        Audit::log('contact_field.created', $field, ['key' => $field->key, 'type' => $field->type]);

        return back()->with('success', __('Field added.'));
    }

    public function updateField(Request $request, CurrentWorkspace $current, int $field): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = CustomField::findOrFail($field);
        $data = $this->fieldData($request);
        $row->update(['label' => $data['label'], 'options' => $data['options']]); // type and key stay fixed (stored values depend on them)
        Audit::log('contact_field.updated', $row);

        return back()->with('success', __('Field saved.'));
    }

    public function destroyField(CurrentWorkspace $current, int $field): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = CustomField::findOrFail($field);
        $row->delete();
        Audit::log('contact_field.deleted', $row, ['key' => $row->key]);

        return back()->with('success', __('Field deleted. Existing values are kept in exports until overwritten.'));
    }

    public function storeTag(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags', 'name')->where('workspace_id', $current->id())],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $tag = Tag::create($data);
        Audit::log('tag.created', $tag, ['name' => $tag->name]);

        return back()->with('success', __('Tag added.'));
    }

    public function updateTag(Request $request, CurrentWorkspace $current, int $tag): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Tag::findOrFail($tag);
        $row->update($request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags', 'name')->where('workspace_id', $current->id())->ignore($row->id)],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]));
        Audit::log('tag.updated', $row);

        return back()->with('success', __('Tag saved.'));
    }

    public function destroyTag(CurrentWorkspace $current, int $tag): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Tag::findOrFail($tag);
        $row->delete();
        Audit::log('tag.deleted', $row, ['name' => $row->name]);

        return back()->with('success', __('Tag deleted.'));
    }

    /** Replace the stage list (create / rename / recolour / reorder / delete in one save). */
    public function saveStages(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'stages' => ['required', 'array', 'min:1', 'max:12'],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'max:60', 'distinct'],
            'stages.*.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        DB::transaction(function () use ($data) {
            $keep = [];
            foreach (array_values($data['stages']) as $i => $s) {
                $row = isset($s['id']) ? LifecycleStage::findOrFail($s['id']) : new LifecycleStage;
                $row->fill(['name' => $s['name'], 'color' => $s['color'], 'sort' => $i])->save();
                $keep[] = $row->id;
            }
            // Contacts in a removed stage fall back to "no stage" (FK nullOnDelete).
            LifecycleStage::whereNotIn('id', $keep)->get()->each->delete();
        });
        Audit::log('contact_stages.saved', null, ['count' => count($data['stages'])]);

        return back()->with('success', __('Stages saved.'));
    }

    /** @return array<string, mixed> */
    private function fieldData(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(CustomField::TYPES)],
            'options' => ['nullable', 'array', 'max:50'],
            'options.*' => ['string', 'max:80'],
        ]);
        $data['options'] = $data['type'] === 'dropdown' ? array_values(array_unique(array_filter(array_map('trim', $data['options'] ?? [])))) : null;

        if ($data['type'] === 'dropdown' && ! $data['options']) {
            throw ValidationException::withMessages(['options' => __('Add at least one option.')]);
        }

        return $data;
    }
}
