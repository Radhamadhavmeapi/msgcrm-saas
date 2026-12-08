<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use App\Support\Audit;
use App\Support\Team\MemberAccess;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->get();
        $user = $request->user();
        $this->authorize('manageMembers', $workspace);

        $allowed = $user->roleIn($workspace) === WorkspaceRole::Owner
            ? WorkspaceRole::assignable()
            : [WorkspaceRole::Manager->value, WorkspaceRole::Agent->value, WorkspaceRole::Viewer->value];

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::in($allowed)],
            'all_numbers' => ['sometimes', 'boolean'],
            'number_ids' => ['nullable', 'array'],
            'number_ids.*' => ['integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        // Agents / viewers: the numbers chosen (none ticked = none); everyone else: every number.
        $limited = in_array($data['role'], [WorkspaceRole::Agent->value, WorkspaceRole::Viewer->value], true) && $request->has('all_numbers') && ! $request->boolean('all_numbers');
        $access = MemberAccess::sanitizeAccess($limited ? ($data['number_ids'] ?? []) : null, $data['branch_id'] ?? null);
        $email = Str::lower($data['email']);

        if ($workspace->users()->where('email', $email)->exists()) {
            return back()->withErrors(['email' => __('This person is already a member.')]);
        }

        // Plan seat limit counts members plus open invitations.
        $max = $workspace->limit('max_agents');
        if ($max !== null && $workspace->users()->count() + WorkspaceInvitation::whereNull('accepted_at')->where('expires_at', '>', now())->count() >= $max) {
            return back()->withErrors(['email' => __('Your plan allows :n team members. Upgrade to invite more.', ['n' => $max])]);
        }

        [$invitation, $token] = WorkspaceInvitation::issue($email, WorkspaceRole::from($data['role']), $user);
        $invitation->forceFill($access)->save();

        // Absolute link built now, on the host the inviter is using (keeps reseller domains white-label).
        $url = $request->getSchemeAndHttpHost().'/invitations/'.$token;
        $notification = new WorkspaceInvitationNotification($workspace->name, $user->name, $invitation->role, $url);

        Audit::log('member.invited', $invitation, ['email' => $email, 'role' => $invitation->role->value], workspaceId: $workspace->id);

        $existing = User::where('email', $email)->first();
        $existing ? $existing->notify($notification) : Notification::route('mail', $email)->notify($notification);

        $this->toast(__('Invitation sent to :email.', ['email' => $email]));

        return back();
    }

    public function destroy(Request $request, CurrentWorkspace $current, int $invitation): RedirectResponse
    {
        $this->authorize('manageMembers', $current->get());

        // Global scope: an id from another workspace is simply not found.
        $row = WorkspaceInvitation::query()->whereNull('accepted_at')->findOrFail($invitation);
        Audit::log('invitation.revoked', $row, ['email' => $row->email]);
        $row->delete();

        $this->toast(__('Invitation revoked.'));

        return back();
    }

    public function show(Request $request, string $token): Response
    {
        $invitation = WorkspaceInvitation::findByToken($token);
        $user = $request->user();

        $state = match (true) {
            $invitation === null => 'invalid',
            $invitation->accepted_at !== null => 'accepted',
            $invitation->expires_at->isPast() => 'expired',
            $user === null => 'guest',
            Str::lower($user->email) !== Str::lower($invitation->email) => 'mismatch',
            default => 'ready',
        };

        if ($state === 'guest') {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('invitations/show', [
            'state' => $state,
            'token' => $token,
            'workspace' => $invitation?->workspace?->name,
            'email' => $invitation?->email,
            'role' => $invitation?->role->value,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = WorkspaceInvitation::findByToken($token);
        $user = $request->user();

        abort_if($invitation === null || ! $invitation->isPending(), 404);
        abort_if(Str::lower($user->email) !== Str::lower($invitation->email), 403);

        $workspace = $invitation->workspace;
        $workspace->users()->syncWithoutDetaching([$user->id => ['role' => $invitation->role->value, 'number_ids' => $invitation->number_ids !== null ? json_encode(array_values($invitation->number_ids)) : null, 'branch_id' => $invitation->branch_id]]);
        $invitation->forceFill(['accepted_at' => now()])->save();
        $user->switchWorkspace($workspace);
        Audit::log('invitation.accepted', $invitation, ['email' => $user->email, 'role' => $invitation->role->value], workspaceId: $workspace->id);

        $this->toast(__('You joined :workspace.', ['workspace' => $workspace->name]));

        return redirect()->route('dashboard');
    }
}
