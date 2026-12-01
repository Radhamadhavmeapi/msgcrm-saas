<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        return Inertia::render('admin/users/index', [
            'users' => User::query()
                ->with('reseller:id,name')
                ->withCount('workspaces')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
                ->latest()
                ->paginate(25)->withQueryString()
                ->through(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'reseller' => $u->reseller?->name,
                    'workspaces' => $u->workspaces_count,
                    'is_super_admin' => $u->is_super_admin,
                    'two_factor' => $u->two_factor_confirmed_at !== null,
                    'verified' => $u->email_verified_at !== null,
                    'suspended' => $u->isSuspended(),
                    'created_at' => $u->created_at->toIso8601String(),
                    'can_act' => ! $u->is_super_admin && ! $u->is($request->user()),
                ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        $this->guardTarget($request, $user);

        $user->forceFill(['suspended_at' => now()])->save();
        Audit::log('user.suspended', $user, ['email' => $user->email]);
        $this->toast(__(':name is suspended and will be signed out.', ['name' => $user->name]));

        return back();
    }

    public function unsuspend(Request $request, User $user): RedirectResponse
    {
        $this->guardTarget($request, $user);

        $user->forceFill(['suspended_at' => null])->save();
        Audit::log('user.unsuspended', $user, ['email' => $user->email]);
        $this->toast(__(':name can sign in again.', ['name' => $user->name]));

        return back();
    }

    /**
     * Super admins (including yourself) cannot be suspended or impersonated from the panel.
     */
    private function guardTarget(Request $request, User $user): void
    {
        abort_if($user->is_super_admin || $user->is($request->user()), 403);
    }
}
