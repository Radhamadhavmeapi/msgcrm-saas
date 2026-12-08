<?php

namespace App\Http\Middleware;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\WhatsNewController;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Ai\Ai;
use App\Support\Audit;
use App\Support\Billing\Expiry;
use App\Support\Branding\Brand;
use App\Support\Panels\Panels;
use App\Support\Permissions\AdminPermissions;
use App\Support\Permissions\WorkspacePermissions;
use App\Support\PlatformVersion;
use App\Support\Push\ChatAlerts;
use App\Support\Push\WebPushSender;
use App\Support\Settings\Settings;
use App\Support\Team\LiveChannels;
use App\Support\Team\MemberAccess;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Time;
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
                'admin' => (bool) $user?->isPlatformAdmin(),
                'superAdmin' => (bool) $user?->is_super_admin,
                // Sub-admins see only the admin modules their role grants (module => view|manage).
                'adminModules' => $user?->isPlatformAdmin() ? AdminPermissions::levels($user) : [],
                // Workspace role permissions for the current member (module => view|manage|null).
                'modules' => ($ws = app(CurrentWorkspace::class)->get()) && $user && ($role = $user->roleIn($ws)) ? WorkspacePermissions::matrix($ws, $role) : null,
                'reseller' => $user ? $user->ownedReseller()->exists() : false,
            ],
            // Panels this user can switch between (the top-bar pill only shows with 2+).
            'panels' => fn () => Panels::for($user),
            'auth' => [
                'user' => $user,
            ],
            // Zone for every time on screen: IST in the admin panel, else the workspace's own (IST when unset).
            'tz' => fn () => $request->is('admin', 'admin/*') ? Time::ADMIN_TZ : Time::zone(),
            'workspace' => fn () => $this->workspace($request),
            'platform' => fn () => PlatformVersion::get(),
            'workspaces' => fn () => $user
                ? $user->workspaces()->orderBy('name')->get()
                    ->map(fn ($w) => ['id' => $w->id, 'name' => $w->name, 'role' => $w->pivot->role])
                : [],
            'impersonating' => fn () => $request->hasSession() && $request->session()->has(Audit::IMPERSONATOR_SESSION_KEY)
                ? ['name' => User::find($request->session()->get(Audit::IMPERSONATOR_SESSION_KEY))?->name ?? '', 'since' => $request->session()->get('impersonation.since'), 'reason' => $request->session()->get('impersonation.reason')]
                : null,
            // One-time values (never stored): generated passwords and test-email results.
            'once' => fn () => array_filter([
                'generatedPassword' => $request->hasSession() ? $request->session()->get('generatedPassword') : null,
                'mailTest' => $request->hasSession() ? $request->session()->get('mailTest') : null,
            ]),
            'announcements' => fn () => $user ? $this->announcements() : [],
            'changelogUnread' => fn () => $user ? WhatsNewController::unread($user) : 0,
            'registrationOpen' => fn () => (bool) Settings::get('registration.enabled'),
            'locale' => $locale,
            'locales' => config('msgsaas.locales'),
            'translations' => fn () => Translations::for($locale),
            'notificationsUnread' => fn () => $user ? $user->unreadNotifications()->count() : 0,
            'dismissedBanners' => fn () => BannerController::dismissed($user),
            // Live Chat alerts: unread chats (tab title / favicon badge), the user's alert settings, Web Push key.
            'chat' => fn () => $user && ($ws = app(CurrentWorkspace::class)->get()) && WorkspacePermissions::can($user, $ws, 'inbox') ? [
                'unread' => Conversation::where('status', 'open')->where('unread_count', '>', 0)->count(),
                'alerts' => ChatAlerts::for($user),
                'vapidPublic' => WebPushSender::configured() ? Settings::get('push.vapid_public') : null,
                'userId' => $user->id,
            ] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Live banner announcements for the current workspace's plan.
     *
     * @return list<array<string, mixed>>
     */
    private function announcements(): array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $role = $workspace ? request()->user()?->roleIn($workspace)?->value : null;

        return Announcement::live()->whereIn('display', ['banner', 'modal'])->latest()->limit(5)->get()
            ->filter(fn (Announcement $a) => $a->targets($workspace, $role))
            ->map(fn (Announcement $a) => $a->only(['id', 'title', 'body', 'level', 'display']) + ['updated' => $a->updated_at->timestamp])
            ->values()->all();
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
            'sending' => ['block' => $workspace->sendingBlock(), 'throttled' => $workspace->throttle_per_hour !== null],
            'billing' => ['state' => $workspace->billingState(), 'expires_at' => $workspace->plan_expires_at?->toIso8601String(), 'grace_ends_at' => $workspace->graceEndsAt()?->toIso8601String(), 'days_left' => Expiry::daysLeft($workspace->plan_expires_at), 'plan_name' => $workspace->plan?->name],
            'usage' => Usage::for($workspace),
            'can' => [
                'manage' => $user->can('update', $workspace),
                'manage_members' => $user->can('manageMembers', $workspace),
                'billing' => $user->can('billing', $workspace),
            ],
            'ai' => app(Ai::class)->configured() && app(Ai::class)->planAllows($workspace),
            // Realtime channel for Live Chat: the workspace one, or a personal one for agents limited to some numbers.
            'live_channel' => LiveChannels::forUser($workspace, $user),
            'masked' => (function () use ($workspace, $user) {
                $row = $workspace->users()->whereKey($user->id)->first()?->pivot;

                return $row ? MemberAccess::compute($workspace, WorkspaceRole::tryFrom($row->role), $row->number_ids, $row->branch_id)[1] : false;
            })(),
        ];
    }
}
