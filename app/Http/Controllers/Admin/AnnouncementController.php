<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/announcements', [
            'announcements' => Announcement::latest()->get()->map(fn (Announcement $a) => [
                ...$a->only(['id', 'title', 'body', 'level', 'plan_ids', 'reseller_ids', 'roles', 'display', 'in_changelog', 'show_banner', 'is_active']),
                'starts_at' => $a->starts_at?->toDateTimeLocalString('minute'),
                'ends_at' => $a->ends_at?->toDateTimeLocalString('minute'),
                'notified_at' => $a->notified_at?->toIso8601String(),
                'live' => Announcement::live()->whereKey($a->id)->exists(),
            ]),
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
            'resellers' => \App\Models\Reseller::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $a = Announcement::create([...$this->validated($request), 'created_by' => $request->user()->id]);
        Audit::log('admin.announcement_created', $a, ['title' => $a->title]);
        $this->notifyIfAsked($request, $a);
        $this->toast(__('Announcement saved.'));

        return back();
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request));
        Audit::log('admin.announcement_updated', $announcement, ['title' => $announcement->title]);
        $this->notifyIfAsked($request, $announcement);
        $this->toast(__('Announcement saved.'));

        return back();
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();
        Audit::log('admin.announcement_deleted', null, ['id' => $announcement->id, 'title' => $announcement->title]);
        $this->toast(__('Announcement deleted.'));

        return back();
    }

    /** Optional in-app notification to the owners/admins of targeted workspaces (once). */
    private function notifyIfAsked(Request $request, Announcement $a): void
    {
        if (! $request->boolean('notify') || $a->notified_at) {
            return;
        }

        $roles = $a->roles ?: [WorkspaceRole::Owner->value, WorkspaceRole::Admin->value];
        $resellers = $a->reseller_ids ? array_map('intval', $a->reseller_ids) : null;
        $users = User::query()
            ->whereNull('suspended_at')
            ->whereHas('workspaces', fn ($w) => $w
                ->whereIn('workspace_user.role', $roles)
                ->when($a->plan_ids, fn ($q) => $q->whereIn('plan_id', $a->plan_ids))
                ->when($resellers !== null, fn ($q) => $q->where(fn ($r) => $r->whereIn('reseller_id', array_filter($resellers))->when(in_array(0, $resellers, true), fn ($x) => $x->orWhereNull('reseller_id')))))
            ->get();

        Notification::send($users, new AnnouncementNotification($a));
        $a->forceFill(['notified_at' => now()])->save();
        Audit::log('admin.announcement_notified', $a, ['recipients' => $users->count()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:2000'],
            'level' => ['required', 'in:info,success,warning'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:plans,id'],
            'reseller_ids' => ['nullable', 'array'],
            'reseller_ids.*' => ['integer', 'min:0'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'in:'.implode(',', Announcement::ROLES)],
            'display' => ['nullable', 'in:banner,modal,none'],
            'in_changelog' => ['boolean'],
            'show_banner' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
        ]);
        $data['display'] ??= ($data['show_banner'] ?? true) ? 'banner' : 'none';
        $data['show_banner'] = $data['display'] !== 'none';
        $data['reseller_ids'] = empty($data['reseller_ids']) ? null : array_values(array_unique(array_map('intval', $data['reseller_ids'])));
        $data['roles'] = empty($data['roles']) ? null : array_values($data['roles']);

        return $data;
    }
}
