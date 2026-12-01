<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('workspaces/create', [
            'hasWorkspaces' => $request->user()->workspaces()->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $reseller = $request->user()->reseller;

        if ($reseller && ! $reseller->canAddWorkspace()) {
            return back()->withErrors(['name' => __('Your account has reached its workspace limit. Please contact support.')]);
        }

        $workspace = Workspace::createFor($request->user(), $data['name']);
        $request->user()->switchWorkspace($workspace);
        Audit::log('workspace.created', $workspace, ['name' => $workspace->name], workspaceId: $workspace->id);

        $this->toast(__('Workspace created.'));

        return redirect()->route('dashboard');
    }

    public function switch(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('view', $workspace);

        $request->user()->switchWorkspace($workspace);

        return redirect()->route('dashboard');
    }

    public function leave(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('view', $workspace);

        abort_if($workspace->owner_id === $request->user()->id, 422, __('The owner cannot leave the workspace.'));

        $workspace->users()->detach($request->user()->id);
        Audit::log('member.left', $request->user(), workspaceId: $workspace->id);
        $request->user()->forceFill(['current_workspace_id' => null])->save();

        $this->toast(__('You left :workspace.', ['workspace' => $workspace->name]));

        return redirect()->route('dashboard');
    }
}
