<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\WaNumber;
use App\Support\Audit;
use App\Support\Crm\CrmSettings;
use App\Support\Messaging\Interactive;
use App\Support\Numbers\NumberSafety;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → WhatsApp: typing indicators, blue ticks and how interactive messages go out (workspaces.crm_settings.whatsapp). */
class WhatsAppSettingsController extends Controller
{
    public const KEYS = ['typing_auto', 'typing_agents', 'read_receipts'];

    public function edit(Request $request, CurrentWorkspace $current): Response
    {
        $ws = $current->get();

        return Inertia::render('settings/whatsapp', [
            'settings' => CrmSettings::get($ws, 'whatsapp'),
            // Numbers switched to text menus after native failures (until when).
            'textMenus' => WaNumber::whereNotNull('interactive_text_until')->where('interactive_text_until', '>', now())->get(['id', 'name', 'phone', 'interactive_text_until'])
                ->map(fn (WaNumber $n) => ['id' => $n->id, 'name' => $n->name ?: ($n->phone ? '+'.$n->phone : '#'.$n->id), 'until' => $n->interactive_text_until->toIso8601String()]),
            'canUpdate' => $request->user()->can('update', $ws),
            'safety' => [
                'recommended' => SendingSafetyController::recommendedFor($ws),
                'values' => [...SendingSafetyController::recommendedFor($ws), 'daily_limit' => null, ...NumberSafety::workspaceOverrides($ws)],
            ],
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('update', $ws);
        $data = $request->validate([...collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => ['required', 'boolean']])->all(), 'interactive' => ['required', Rule::in(Interactive::MODES)]]);
        $data = [...array_map('boolval', Arr::only($data, self::KEYS)), 'interactive' => $data['interactive']];

        $before = CrmSettings::get($ws, 'whatsapp');
        $ws->forceFill(['crm_settings' => array_replace_recursive($ws->crm_settings ?? [], ['whatsapp' => $data])])->save();
        Audit::log('workspace.whatsapp_settings_updated', $ws, ['before' => $before, 'after' => CrmSettings::get($ws->fresh(), 'whatsapp')], workspaceId: $ws->id);
        $this->toast(__('WhatsApp settings saved.'));

        return back();
    }
}
