<?php

namespace App\Http\Controllers\Settings;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ExportLog;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\WorkspaceInvitation;
use App\Support\Audit;
use App\Support\Crm\CrmSettings;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\Team\MemberAccess;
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
                'number_ids' => $member->pivot->number_ids ? array_map('intval', json_decode($member->pivot->number_ids, true) ?: []) : null,
                'branch_id' => $member->pivot->branch_id,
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
            'roleMatrix' => collect(['owner', ...WorkspacePermissions::EDITABLE_ROLES])->mapWithKeys(fn ($r) => [$r => WorkspacePermissions::matrix($workspace, $r)]),
            'canEditRoles' => $role === WorkspaceRole::Owner,
            // Number access, branches, masking and the export log (Team phase 2).
            'numbers' => WaNumber::orderBy('id')->get()->map(fn (WaNumber $n) => [...$n->badge(), 'name' => $n->name, 'branch_id' => $n->branch_id])->values(),
            'branches' => Branch::orderBy('name')->get(['id', 'name'])->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'number_ids' => WaNumber::where('branch_id', $b->id)->pluck('id')->map(fn ($i) => (int) $i)->values()]),
            'team' => ['mask_numbers' => (bool) CrmSettings::get($workspace, 'team.mask_numbers'), 'manager_export' => (bool) CrmSettings::get($workspace, 'team.manager_export')],
            'exportLog' => $user->can('manageMembers', $workspace)
                ? ExportLog::with('user:id,name')->latest('id')->limit(50)->get()->map(fn (ExportLog $l) => ['id' => $l->id, 'user' => $l->user?->name, 'kind' => $l->kind, 'details' => $l->details, 'at' => $l->created_at?->toIso8601String()])
                : [],
        ]);
    }

    /** Which numbers (and branch) an agent / viewer may use. Empty number list = every number. */
    public function access(Request $request, CurrentWorkspace $current, User $member): RedirectResponse
    {
        $workspace = $current->get();
        abort_unless($member->belongsToWorkspace($workspace), 404);
        $this->authorize('manageMember', [$workspace, $member]);
        $data = $request->validate(['all_numbers' => ['boolean'], 'number_ids' => ['nullable', 'array'], 'number_ids.*' => ['integer'], 'branch_id' => ['nullable', 'integer']]);

        $access = MemberAccess::sanitizeAccess($request->boolean('all_numbers') ? null : ($data['number_ids'] ?? []), $data['branch_id'] ?? null);
        $workspace->users()->updateExistingPivot($member->id, ['number_ids' => $access['number_ids'] === null ? null : json_encode($access['number_ids']), 'branch_id' => $access['branch_id']]);
        Audit::log('member.access_changed', $member, ['email' => $member->email, 'numbers' => $access['number_ids'] ?? 'all', 'branch_id' => $access['branch_id']], workspaceId: $workspace->id);
        $this->toast(__('Number access updated.'));

        return back();
    }

    /** Hide customer numbers from agents; let managers export. Owner / admin. */
    public function team(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->get();
        $this->authorize('manageMembers', $workspace);
        $data = $request->validate(['mask_numbers' => ['required', 'boolean'], 'manager_export' => ['required', 'boolean']]);
        $crm = $workspace->crm_settings ?? [];
        $crm['team'] = ['mask_numbers' => (bool) $data['mask_numbers'], 'manager_export' => (bool) $data['manager_export']];
        $workspace->forceFill(['crm_settings' => $crm])->save();
        Audit::log('workspace.team_settings', $workspace, $crm['team'], workspaceId: $workspace->id);
        $this->toast(__('Team settings saved.'));

        return back();
    }

    /** Branches: groups of numbers ("Ahmedabad", "Mumbai"); members can be limited to one. */
    public function storeBranch(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('manageMembers', $current->get());
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'number_ids' => ['nullable', 'array'], 'number_ids.*' => ['integer']]);
        $b = Branch::create(['name' => $data['name']]);
        WaNumber::whereIn('id', $data['number_ids'] ?? [])->update(['branch_id' => $b->id]);
        Audit::log('branch.created', $b, ['name' => $b->name]);
        $this->toast(__('Branch added.'));

        return back();
    }

    public function updateBranch(Request $request, CurrentWorkspace $current, int $branch): RedirectResponse
    {
        $this->authorize('manageMembers', $current->get());
        $b = Branch::findOrFail($branch);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'number_ids' => ['nullable', 'array'], 'number_ids.*' => ['integer']]);
        $b->update(['name' => $data['name']]);
        WaNumber::where('branch_id', $b->id)->whereNotIn('id', $data['number_ids'] ?? [])->update(['branch_id' => null]);
        WaNumber::whereIn('id', $data['number_ids'] ?? [])->update(['branch_id' => $b->id]);
        Audit::log('branch.updated', $b, ['name' => $b->name, 'numbers' => $data['number_ids'] ?? []]);
        $this->toast(__('Branch saved.'));

        return back();
    }

    public function destroyBranch(Request $request, CurrentWorkspace $current, int $branch): RedirectResponse
    {
        $this->authorize('manageMembers', $current->get());
        $b = Branch::findOrFail($branch);
        Audit::log('branch.deleted', $b, ['name' => $b->name]);
        $b->delete(); // numbers and members lose the branch (null on delete)
        $this->toast(__('Branch removed.'));

        return back();
    }

    /** Owner adjusts what admins, agents and viewers may see (view) or change (manage) per module. */
    public function roles(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->get();
        abort_unless($request->user()->roleIn($workspace) === WorkspaceRole::Owner, 403);
        $data = $request->validate(['matrix' => ['nullable', 'array'], 'reset' => ['sometimes', 'boolean']]);

        $before = collect(WorkspacePermissions::EDITABLE_ROLES)->mapWithKeys(fn ($r) => [$r => WorkspacePermissions::matrix($workspace, $r)])->all();
        $workspace->forceFill(['role_permissions' => $request->boolean('reset') ? null : WorkspacePermissions::sanitize($data['matrix'] ?? [])])->save();
        $after = collect(WorkspacePermissions::EDITABLE_ROLES)->mapWithKeys(fn ($r) => [$r => WorkspacePermissions::matrix($workspace, $r)])->all();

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
            WorkspaceRole::Admin => [WorkspaceRole::Manager->value, WorkspaceRole::Agent->value, WorkspaceRole::Viewer->value],
            default => [],
        };
    }
}
