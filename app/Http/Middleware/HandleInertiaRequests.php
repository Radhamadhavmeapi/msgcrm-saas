<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Audit;
use App\Support\Branding\Brand;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Translations;
use App\Support\Usage;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'name' => app(Brand::class)->appName,
            'brand' => fn () => app(Brand::class)->toArray(),
            'access' => fn () => [
                'admin' => (bool) $user?->is_super_admin,
                'reseller' => $user ? $user->ownedReseller()->exists() : false,
            ],
            'auth' => [
                'user' => $user,
            ],
            'workspace' => fn () => $this->workspace($request),
            'workspaces' => fn () => $user
                ? $user->workspaces()->orderBy('name')->get()
                    ->map(fn ($w) => ['id' => $w->id, 'name' => $w->name, 'role' => $w->pivot->role])
                : [],
            'impersonating' => fn () => $request->hasSession() && $request->session()->has(Audit::IMPERSONATOR_SESSION_KEY)
                ? ['name' => User::find($request->session()->get(Audit::IMPERSONATOR_SESSION_KEY))?->name ?? '']
                : null,
            'locale' => $locale,
            'locales' => config('msgsaas.locales'),
            'translations' => fn () => Translations::for($locale),
            'notificationsUnread' => fn () => $user ? $user->unreadNotifications()->count() : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function workspace(Request $request): ?array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $user = $request->user();

        if (! $workspace || ! $user) {
            return null;
        }

        return [
            'id' => $workspace->id,
            'name' => $workspace->name,
            'role' => $workspace->pivot?->role ?? $user->roleIn($workspace)?->value,
            'status' => $workspace->status,
            'plan' => $workspace->planLimits(),
            'usage' => Usage::for($workspace),
            'can' => [
                'manage' => $user->can('update', $workspace),
                'manage_members' => $user->can('manageMembers', $workspace),
                'billing' => $user->can('billing', $workspace),
            ],
        ];
    }
}
