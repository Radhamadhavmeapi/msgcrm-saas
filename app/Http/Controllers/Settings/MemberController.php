<?php

namespace App\Http\Controllers\Settings;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Support\Audit;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $workspace = $current->get();
        $user = $request->user();

        $members = $workspace->users()->orderBy('workspace_user.id')->get()
            ->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->pivot->role,
                'joined_at' => $member->pivot->created_at?->toIso8601String(),
                'is_you' => $member->is($user),
                'can_manage' => $user->can('manageMember', [$workspace, $member]),
            ]);

        // Scoped to the current workspace by the BelongsToWorkspace global scope.
        $invitations = WorkspaceInvitation::query()
            ->whereNull('accepted_at')
            ->latest()
            ->get()
            ->map(fn (WorkspaceInvitation $i) => [
                'id' => $i->id,
                'email' => $i->email,
                'role' => $i->role->value,
                'expires_at' => $i->expires_at->toIso8601String(),
                'expired' => $i->expires_at->isPast(),
            ]);

        $role = $user->roleIn($workspace);

        return Inertia::render('settings/members', [
            'members' => $members,
            'invitations' => $user->can('manageMembers', $workspace) ? $invitations : [],
            'canInvite' => $user->can('manageMembers', $workspace),
            'invitableRoles' => $this->assignableBy($user, $workspace),
            'canLeave' => $role !== WorkspaceRole::Owner,
            'workspaceId' => $workspace->id,
            'modules' => collect(WorkspacePermissions::MODULES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'roleMatrix' => collect(['owner', 'admin', 'agent', 'viewer'])->mapWithKeys(fn ($r) => [$r => WorkspacePermissions::matrix($workspace, $r)]),
            'canEditRoles' => $role === WorkspaceRole::Owner,
        ]);
    }

    /** Owner adjusts what admins, agents and viewers may see (view) or change (manage) per module. */
    public function roles(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->get();
        abort_unless($request->user()->roleIn($workspace) === WorkspaceRole::Owner, 403);
        $data = $request->validate(['matrix' => ['nullable', 'array'], 'reset' => ['sometimes', 'boolean']]);

        $before = collect(['admin', 'agent', 'viewer'])->mapWithKeys(fn ($r) => [$r => WorkspacePermissions::matrix($workspace, $r)])->all();
        $workspace->forceFill(['role_permissions' => $request->boolean('reset') ? null : WorkspacePermissions::sanitize($data['matrix'] ?? [])])->save();
        $after = collect(['admin', 'agent', 'viewer'])->mapWithKeys(fn ($r) => [$r => WorkspacePermissions::matrix($workspace, $r)])->all();

        $changes = [];
        foreach ($after as $r => $mods) {
            foreach ($mods as $m => $level) {
                if (($before[$r][$m] ?? null) !== $level) {
                    $changes[] = "{$r}.{$m}: ".($before[$r][$m] ?? 'none').' -> '.($level ?? 'none');
                }
            }
        }
        Audit::log('workspace.roles_updated', $workspace, ['changes' => $changes, 'reset' => $request->boolean('reset')], workspaceId: $workspace->id);
        $this->toast($request->boolean('reset') ? __('Role permissions reset to the defaults.') : __('Role permissions saved.'));

        return back();
    }

    public function update(Request $request, CurrentWorkspace $current, User $member): RedirectResponse
    {
        $workspace = $current->get();
        abort_unless($member->belongsToWorkspace($workspace), 404);
        $this->authorize('manageMember', [$workspace, $member]);

        $data = $request->validate([
            'role' => ['required', Rule::in($this->assignableBy($request->user(), $workspace))],
        ]);

        $from = $member->roleIn($workspace)?->value;
        $workspace->users()->updateExistingPivot($member->id, ['role' => $data['role']]);
        Audit::log('member.role_changed', $member, ['email' => $member->email, 'from' => $from, 'to' => $data['role']], workspaceId: $workspace->id);

        $this->toast(__('Role updated.'));

        return back();
    }

    public function destroy(Request $request, CurrentWorkspace $current, User $member): RedirectResponse
    {
        $workspace = $current->get();
        abort_unless($member->belongsToWorkspace($workspace), 404);
        $this->authorize('manageMember', [$workspace, $member]);

        $workspace->users()->detach($member->id);
        Audit::log('member.removed', $member, ['email' => $member->email], workspaceId: $workspace->id);

        if ($member->current_workspace_id === $workspace->id) {
            $member->forceFill(['current_workspace_id' => null])->save();
        }

        $this->toast(__(':name was removed from the workspace.', ['name' => $member->name]));

        return back();
    }

    /**
     * @return list<string>
     */
    private function assignableBy(User $user, $workspace): array
    {
        return match ($user->roleIn($workspace)) {
            WorkspaceRole::Owner => WorkspaceRole::assignable(),
            WorkspaceRole::Admin => [WorkspaceRole::Agent->value, WorkspaceRole::Viewer->value],
            default => [],
        };
    }
}
