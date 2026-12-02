<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\SavedView;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Saved list filters: private, or shared with the team (sharing needs owner/admin). */
class SavedViewController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate([
            'page' => ['required', Rule::in(SavedView::PAGES)],
            'name' => ['required', 'string', 'max:60'],
            'filters' => ['present', 'array'],
            'filters.*' => ['nullable'],
            'shared' => ['boolean'],
        ]);
        $shared = ! empty($data['shared']) && $request->user()->can('update', $current->get());
        SavedView::create([...$data, 'filters' => array_filter($data['filters'], fn ($v) => $v !== null && $v !== ''), 'shared' => $shared, 'user_id' => $request->user()->id]);

        return back()->with('success', $shared ? __('View saved and shared with your team.') : __('View saved.'));
    }

    public function destroy(Request $request, CurrentWorkspace $current, int $view): RedirectResponse
    {
        $v = SavedView::findOrFail($view);
        abort_unless($v->user_id === $request->user()->id || ($v->shared && $request->user()->can('update', $current->get())), 403);
        $v->delete();

        return back();
    }
}
