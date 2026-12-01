<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();

        abort_if($user->is_super_admin || $user->is($admin), 403);
        abort_if($user->isSuspended(), 422, __('Unsuspend the user before impersonating them.'));
        abort_if($request->session()->has(Audit::IMPERSONATOR_SESSION_KEY), 422);

        // Logged before switching, so the actor is the admin.
        Audit::log('impersonation.started', $user, ['email' => $user->email], actor: $admin);

        // Key first, so the auth.login row for $user records who is really behind it.
        $request->session()->put(Audit::IMPERSONATOR_SESSION_KEY, $admin->id);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect('/dashboard');
    }

    public function stop(Request $request): RedirectResponse
    {
        $adminId = $request->session()->get(Audit::IMPERSONATOR_SESSION_KEY);
        abort_unless($adminId, 403);

        $admin = User::find($adminId);
        $impersonated = $request->user();

        // Logged while still impersonating, so the row carries both actor and impersonator.
        Audit::log('impersonation.stopped', $impersonated, ['email' => $impersonated?->email]);

        $request->session()->forget(Audit::IMPERSONATOR_SESSION_KEY);

        if (! $admin?->is_super_admin) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return redirect()->route('admin.users.index');
    }
}
