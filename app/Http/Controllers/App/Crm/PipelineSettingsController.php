<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\MessageTemplate;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Crm\CrmSettings;
use App\Support\Crm\StageAutomations;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pipeline settings (owners/admins): pipelines, stages + automations, reasons, currency, CRM settings. */
class PipelineSettingsController extends Controller
{
    public function show(Request $request, CurrentWorkspace $current): Response
    {
        Pipeline::ensureDefault();

        return Inertia::render('pipeline/settings', [
            'pipelines' => Pipeline::with('stages')->withCount('deals')->orderBy('sort')->orderBy('id')->get()->map(fn (Pipeline $p) => [
                'id' => $p->id, 'name' => $p->name, 'is_default' => $p->is_default, 'deals' => $p->deals_count,
                'stages' => $p->stages->map(fn (PipelineStage $s) => [...$s->only(['id', 'name', 'color', 'probability', 'type']), 'automations' => $s->automations ?? [], 'deals' => Deal::where('stage_id', $s->id)->count()]),
            ]),
            'settings' => CrmSettings::for($current->get()),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'numbers' => WaNumber::orderBy('id')->get(['id', 'name', 'phone']),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'members' => $current->get()->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $p = Pipeline::create(['name' => $data['name'], 'sort' => (int) Pipeline::max('sort') + 1]);
        foreach (Pipeline::DEFAULT_STAGES as $i => [$name, $color, $prob, $type]) {
            $p->stages()->create(['name' => __($name), 'color' => $color, 'probability' => $prob, 'type' => $type, 'sort' => $i]);
        }
        Audit::log('pipeline.created', $p, ['name' => $p->name]);

        return back()->with('success', __('Pipeline created.'));
    }

    /** Save a pipeline's name and its full stage list (add / rename / reorder / delete, automations). */
    public function update(Request $request, CurrentWorkspace $current, int $pipeline): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $p = Pipeline::with('stages')->findOrFail($pipeline);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'is_default' => ['boolean'],
            'stages' => ['required', 'array', 'min:2', 'max:20'],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'max:60'],
            'stages.*.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'stages.*.probability' => ['required', 'integer', 'min:0', 'max:100'],
            'stages.*.type' => ['required', Rule::in(PipelineStage::TYPES)],
            ...collect(StageAutomations::rules())->mapWithKeys(fn ($r, $k) => ['stages.*.'.$k => $r])->all(),
        ]);
        $types = collect($data['stages'])->pluck('type');
        if (! $types->contains('open')) {
            throw ValidationException::withMessages(['stages' => __('Keep at least one open stage.')]);
        }
        $keep = collect($data['stages'])->pluck('id')->filter()->map(fn ($id) => (int) $id);
        $removed = $p->stages->reject(fn ($s) => $keep->contains($s->id));
        if ($removed->isNotEmpty() && Deal::whereIn('stage_id', $removed->pluck('id'))->exists()) {
            throw ValidationException::withMessages(['stages' => __('Move the deals out of a stage before removing it.')]);
        }

        DB::transaction(function () use ($p, $data, $removed) {
            $p->update(['name' => $data['name']]);
            if (! empty($data['is_default'])) {
                Pipeline::query()->update(['is_default' => false]);
                $p->forceFill(['is_default' => true])->save();
            }
            PipelineStage::whereIn('id', $removed->pluck('id'))->delete();
            foreach (array_values($data['stages']) as $i => $s) {
                $row = ! empty($s['id']) ? $p->stages->firstWhere('id', (int) $s['id']) : null;
                $attrs = ['name' => $s['name'], 'color' => $s['color'], 'probability' => $s['type'] === 'won' ? 100 : ($s['type'] === 'lost' ? 0 : $s['probability']), 'type' => $s['type'], 'sort' => $i, 'automations' => array_values($s['automations'] ?? []) ?: null];
                $row ? $row->update($attrs) : $p->stages()->create($attrs);
            }
        });
        Audit::log('pipeline.updated', $p, ['name' => $p->name, 'stages' => count($data['stages'])]);

        return back()->with('success', __('Pipeline saved.'));
    }

    public function destroy(CurrentWorkspace $current, int $pipeline): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $p = Pipeline::withCount('deals')->findOrFail($pipeline);
        if ($p->deals_count > 0 || Pipeline::count() <= 1) {
            throw ValidationException::withMessages(['pipeline' => __('Only an empty pipeline can be deleted, and one must remain.')]);
        }
        $p->delete();
        Audit::log('pipeline.deleted', $p, ['name' => $p->name]);

        return back()->with('success', __('Pipeline deleted.'));
    }

    public function settings(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([...CrmSettings::rules(), 'quotation.logo_media_id' => ['nullable', 'integer']]);
        $ws = $current->get();
        $data['currency'] = strtoupper($data['currency']);
        $merged = array_replace_recursive($ws->crm_settings ?? [], $data);
        foreach (['won_reasons', 'lost_reasons'] as $k) {
            if (array_key_exists($k, $data)) {
                $merged[$k] = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $data[$k]))));
            }
        }
        $ws->forceFill(['crm_settings' => $merged])->save();
        Audit::log('crm.settings_updated', $ws, ['keys' => array_keys($data)], workspaceId: $ws->id);

        return back()->with('success', __('CRM settings saved.'));
    }
}
