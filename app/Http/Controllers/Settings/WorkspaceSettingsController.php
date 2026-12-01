<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceSettingsController extends Controller
{
    public function edit(Request $request, CurrentWorkspace $current): Response
    {
        $workspace = $current->get();

        return Inertia::render('settings/workspace', [
            'settings' => $workspace->only(['id', 'name', 'timezone']),
            'timezones' => DateTimeZone::listIdentifiers(),
            'canUpdate' => $request->user()->can('update', $workspace),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->get();
        $this->authorize('update', $workspace);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
        ]);
        $before = $workspace->only(array_keys($data));
        $workspace->update($data);

        Audit::log('workspace.updated', $workspace, ['before' => $before, 'after' => $workspace->only(array_keys($data))], workspaceId: $workspace->id);

        $this->toast(__('Workspace settings saved.'));

        return back();
    }
}
