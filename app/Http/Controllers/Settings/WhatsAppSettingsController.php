<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Crm\CrmSettings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → WhatsApp: typing indicators and blue ticks (workspaces.crm_settings.whatsapp). */
class WhatsAppSettingsController extends Controller
{
    public const KEYS = ['typing_auto', 'typing_agents', 'read_receipts'];

    public function edit(Request $request, CurrentWorkspace $current): Response
    {
        $ws = $current->get();

        return Inertia::render('settings/whatsapp', [
            'settings' => CrmSettings::get($ws, 'whatsapp'),
            'canUpdate' => $request->user()->can('update', $ws),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('update', $ws);
        $data = $request->validate(collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => ['required', 'boolean']])->all());

        $before = CrmSettings::get($ws, 'whatsapp');
        $ws->forceFill(['crm_settings' => array_replace_recursive($ws->crm_settings ?? [], ['whatsapp' => array_map('boolval', $data)])])->save();
        Audit::log('workspace.whatsapp_settings_updated', $ws, ['before' => $before, 'after' => CrmSettings::get($ws->fresh(), 'whatsapp')], workspaceId: $ws->id);
        $this->toast(__('WhatsApp settings saved.'));

        return back();
    }
}
