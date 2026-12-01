<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\IntegrationEvent;
use App\Models\MessageTemplate;
use App\Models\Tag;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Store and automation-tool connections. Owners/admins manage them. */
class IntegrationController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $this->authorize('update', $current->get());
        $rows = Integration::latest('id')->get();

        return Inertia::render('integrations/index', [
            'integrations' => $rows->map(fn (Integration $i) => [
                ...$i->only(['id', 'type', 'name', 'wa_number_id', 'settings', 'is_active', 'events_count', 'last_event_at']),
                'url' => route('hooks.integrations', $i->token),
                'has_secret' => filled($i->secret),
                'log' => IntegrationEvent::where('integration_id', $i->id)->latest('id')->limit(8)->get(['event', 'status', 'summary', 'created_at']),
            ]),
            'events' => Integration::EVENTS,
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name']),
            'numbers' => WaNumber::get(['id', 'name', 'phone']),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, ?int $integration = null): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'type' => [$integration ? 'sometimes' : 'required', Rule::in(Integration::TYPES)],
            'name' => ['required', 'string', 'max:120'],
            'secret' => ['nullable', 'string', 'max:200'],
            'wa_number_id' => ['nullable', 'integer'],
            'settings' => ['nullable', 'array'],
            'settings.rules' => ['nullable', 'array'],
            'settings.rules.*.enabled' => ['boolean'],
            'settings.rules.*.template_id' => ['nullable', 'integer'],
            'settings.rules.*.text' => ['nullable', 'string', 'max:2000'],
            'settings.rules.*.delay_minutes' => ['nullable', 'integer', 'between:15,10080'],
            'settings.tag_id' => ['nullable', 'integer'],
            'settings.create_contacts' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $row = $integration ? Integration::findOrFail($integration) : new Integration(['token' => Str::random(40), 'type' => $data['type']]);
        $settings = $data['settings'] ?? [];
        $settings['tag_id'] = ! empty($settings['tag_id']) ? Tag::findOrFail($settings['tag_id'])->id : null;
        foreach ($settings['rules'] ?? [] as $event => $rule) {
            abort_unless(in_array($event, Integration::EVENTS[$row->type] ?? [], true), 422);
            if (! empty($rule['template_id'])) {
                MessageTemplate::findOrFail($rule['template_id']);
            }
        }

        $row->fill([
            'name' => $data['name'],
            'wa_number_id' => ! empty($data['wa_number_id']) ? WaNumber::findOrFail($data['wa_number_id'])->id : null,
            'settings' => $settings,
            'is_active' => $data['is_active'] ?? true,
        ]);
        if (array_key_exists('secret', $data) && $data['secret'] !== null) {
            $row->secret = $data['secret'] === '' ? null : $data['secret'];
        }
        $row->save();
        Audit::log($integration ? 'integration.updated' : 'integration.created', $row, ['type' => $row->type]);

        return back()->with('success', __('Integration saved.'));
    }

    public function destroy(CurrentWorkspace $current, int $integration): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Integration::findOrFail($integration);
        $row->delete();
        Audit::log('integration.deleted', $row, ['type' => $row->type]);

        return back()->with('success', __('Integration removed. Its webhook address stops working.'));
    }
}
