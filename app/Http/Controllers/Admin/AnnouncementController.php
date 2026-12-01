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
                ...$a->only(['id', 'title', 'body', 'level', 'plan_ids', 'show_banner', 'is_active']),
                'starts_at' => $a->starts_at?->toDateTimeLocalString('minute'),
                'ends_at' => $a->ends_at?->toDateTimeLocalString('minute'),
                'notified_at' => $a->notified_at?->toIso8601String(),
                'live' => Announcement::live()->whereKey($a->id)->exists(),
            ]),
            'plans' => Plan::whereNull('reseller_id')->orderBy('sort')->get(['id', 'name']),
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

        $users = User::query()
            ->whereNull('suspended_at')
            ->whereHas('workspaces', fn ($w) => $w
                ->whereIn('workspace_user.role', [WorkspaceRole::Owner->value, WorkspaceRole::Admin->value])
                ->when($a->plan_ids, fn ($q) => $q->whereIn('plan_id', $a->plan_ids)))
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
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:2000'],
            'level' => ['required', 'in:info,success,warning'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:plans,id'],
            'show_banner' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
        ]);
    }
}
