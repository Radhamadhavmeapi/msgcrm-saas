<?php

namespace App\Http\Controllers\App\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Segment;
use App\Support\Audit;
use App\Support\Contacts\ContactFilter;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Audiences: static lists and dynamic (saved filter) segments. */
class SegmentController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        return Inertia::render('contacts/segments', [
            'segments' => Segment::orderBy('name')->get()->map(fn (Segment $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'type' => $s->type,
                'filters' => (object) ($s->filters ?? []),
                'count' => $s->contactsQuery()->count(),
                'updated_at' => $s->updated_at?->toIso8601String(),
            ]),
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(['static', 'dynamic'])],
            'filters' => ['array'],
        ]);
        $segment = Segment::create(['name' => $data['name'], 'type' => $data['type'], 'filters' => $data['type'] === 'dynamic' ? ContactFilter::clean($data['filters'] ?? []) : null]);
        Audit::log('segment.created', $segment, ['type' => $segment->type]);

        return back()->with('success', __('Segment saved.'));
    }

    public function update(Request $request, CurrentWorkspace $current, int $segment): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Segment::findOrFail($segment);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'filters' => ['array']]);
        $row->update(['name' => $data['name'], ...($row->type === 'dynamic' && isset($data['filters']) ? ['filters' => ContactFilter::clean($data['filters'])] : [])]);
        Audit::log('segment.updated', $row);

        return back()->with('success', __('Segment saved.'));
    }

    public function destroy(CurrentWorkspace $current, int $segment): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $row = Segment::findOrFail($segment);
        $row->delete();
        Audit::log('segment.deleted', $row, ['name' => $row->name]);

        return back()->with('success', __('Segment deleted.'));
    }

    /** Remove contacts from a static list. */
    public function detach(Request $request, CurrentWorkspace $current, int $segment): RedirectResponse
    {
        $row = Segment::where('type', 'static')->findOrFail($segment);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $row->contacts()->detach($ids);
        Audit::log('segment.contacts_removed', $row, ['count' => count($ids)]);

        return back();
    }
}
