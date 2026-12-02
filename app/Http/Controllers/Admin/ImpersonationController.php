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
        $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']])['reason']);

        // Logged before switching, so the actor is the admin.
        Audit::log('impersonation.started', $user, ['email' => $user->email, 'reason' => $reason], actor: $admin);

        // Key first, so the auth.login row for $user records who is really behind it.
        $request->session()->put(Audit::IMPERSONATOR_SESSION_KEY, $admin->id);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('impersonation', ['since' => now()->toIso8601String(), 'reason' => $reason, 'admin_email' => $admin->email]);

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

        $started = $request->session()->get('impersonation.since');
        $request->session()->forget([Audit::IMPERSONATOR_SESSION_KEY, 'impersonation']);
        if ($started) {
            Audit::log('impersonation.duration', $impersonated, ['minutes' => (int) round(now()->diffInMinutes($started, true))], actor: $admin);
        }

        if (! $admin?->is_super_admin) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return $impersonated ? redirect()->route('admin.users.show', $impersonated->id) : redirect()->route('admin.users.index');
    }
}
