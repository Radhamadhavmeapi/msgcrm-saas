<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\Audit;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use App\Support\Time;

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
        $request->user()->fill(collect($request->validated())->except('current_password')->all());

        $oldEmail = $request->user()->getOriginal('email');
        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged && $request->session()->has(Audit::IMPERSONATOR_SESSION_KEY)) {
            return back()->withErrors(['email' => __('The email cannot be changed while impersonating.')]);
        }

        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($emailChanged) {
            Audit::log('profile.email_changed', $request->user(), ['from' => $oldEmail, 'to' => $request->user()->email]);
            // Tell the old address, so a hijacked session can't quietly take over the account.
            $name = (string) (Settings::get('general.platform_name') ?: config('app.name'));
            rescue(fn () => Mail::raw(
                __("The email address of your :app account was changed from :old to :new on :when.\n\nIf you did not do this, reset your password and contact support right away.", ['app' => $name, 'old' => $oldEmail, 'new' => $request->user()->email, 'when' => Time::full(now())]),
                fn ($m) => $m->to($oldEmail)->subject(__('Your :app email address was changed', ['app' => $name])),
            ), null, true);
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
