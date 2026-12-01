<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\Audit;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $oldEmail = $request->user()->getOriginal('email');
        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($emailChanged) {
            Audit::log('profile.email_changed', $request->user(), ['from' => $oldEmail, 'to' => $request->user()->email]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        // A reseller account has customers depending on it: closing it is a support task.
        if ($user->ownedReseller()->exists()) {
            return back()->withErrors(['password' => __('Reseller accounts are closed by support. Please contact us.')]);
        }

        Audit::log('account.deleted', $user, ['email' => $user->email]);

        Auth::logout();

        // "All of its resources": workspaces the user owns go with it (members/invitations cascade).
        DB::transaction(function () use ($user) {
            $user->ownedWorkspaces()->each(fn ($workspace) => $workspace->delete());
            $user->forceDelete(); // the user asked for permanent deletion
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
