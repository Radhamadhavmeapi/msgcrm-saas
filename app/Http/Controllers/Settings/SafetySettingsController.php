<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Crm\CrmSettings;
use App\Support\Safety\Safety;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Safety: anti-fraud hints for this workspace (all on by default). */
class SafetySettingsController extends Controller
{
    public function edit(Request $request, CurrentWorkspace $current): Response
    {
        $ws = $current->get();
        $s = (array) CrmSettings::get($ws, 'safety');

        return Inertia::render('settings/safety', [
            'settings' => collect(Safety::TOGGLES)->mapWithKeys(fn ($t) => [$t => (bool) ($s[$t] ?? true)]),
            'canUpdate' => $request->user()->can('update', $ws),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('update', $ws);
        $data = $request->validate(collect(Safety::TOGGLES)->mapWithKeys(fn ($t) => [$t => ['required', 'boolean']])->all());
        $data = array_map('boolval', $data);
        $crm = $ws->crm_settings ?? [];
        $before = $crm['safety'] ?? [];
        $crm['safety'] = $data;
        $ws->forceFill(['crm_settings' => $crm])->save();
        Safety::forget();
        Audit::log('workspace.safety_settings_updated', $ws, ['before' => $before, 'after' => $data], workspaceId: $ws->id);
        $this->toast(__('Safety settings saved.'));

        return back();
    }
}
