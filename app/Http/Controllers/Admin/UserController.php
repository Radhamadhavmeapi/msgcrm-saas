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
        $status = $request->query('status');

        return Inertia::render('admin/users/index', [
            'users' => User::query()
                ->with('reseller:id,name')
                ->withCount('workspaces')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
                ->when($status === 'active', fn ($q) => $q->whereNull('suspended_at'))
                ->when($status === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
                ->when($status === 'admins', fn ($q) => $q->where('is_super_admin', true))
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
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'all' => User::count(),
                'active' => User::whereNull('suspended_at')->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'admins' => User::where('is_super_admin', true)->count(),
            ],
        ]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:suspend,unsuspend'],
        ]);
        $suspend = $data['action'] === 'suspend';

        // Super admins and yourself are never touched by bulk actions.
        $count = 0;
        User::whereIn('id', $data['ids'])
            ->where('is_super_admin', false)
            ->whereKeyNot($request->user()->id)
            ->each(function (User $user) use ($suspend, &$count) {
                if ($user->isSuspended() === $suspend) {
                    return;
                }
                $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();
                Audit::log($suspend ? 'user.suspended' : 'user.unsuspended', $user, ['email' => $user->email, 'bulk' => true]);
                $count++;
            });

        $this->toast(trans_choice(':count user updated.|:count users updated.', $count, ['count' => $count]));

        return back();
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
