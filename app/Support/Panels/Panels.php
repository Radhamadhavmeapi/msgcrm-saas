<?php

namespace App\Support\Panels;

use App\Models\User;
use Illuminate\Http\Request;

/** The panels a user can open (workspace app, reseller panel, admin panel) and the one they were last in. */
class Panels
{
    public const WORKSPACE = 'workspace';

    public const RESELLER = 'reseller';

    public const ADMIN = 'admin';

    public const HOME = [self::WORKSPACE => '/dashboard', self::RESELLER => '/reseller', self::ADMIN => '/admin'];

    /** @return list<array{key: string, label: string, href: string}> */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return array_values(array_filter([
            $user->workspaces()->exists() ? ['key' => self::WORKSPACE, 'label' => 'Workspace', 'href' => self::HOME[self::WORKSPACE]] : null,
            $user->ownedReseller()->exists() ? ['key' => self::RESELLER, 'label' => 'Reseller panel', 'href' => self::HOME[self::RESELLER]] : null,
            $user->isPlatformAdmin() ? ['key' => self::ADMIN, 'label' => 'Admin panel', 'href' => self::HOME[self::ADMIN]] : null,
        ]));
    }

    /** Which panel a request belongs to (null for shared pages: settings, help, notifications…). */
    public static function ofRequest(Request $request): ?string
    {
        $path = $request->path();

        return match (true) {
            $path === 'admin' || str_starts_with($path, 'admin/') => self::ADMIN,
            $path === 'reseller' || str_starts_with($path, 'reseller/') => self::RESELLER,
            in_array('workspace', $request->route()?->gatherMiddleware() ?? [], true) => self::WORKSPACE,
            default => null,
        };
    }

    /** Where to land after login: the last panel if the user can still open it, else the app. */
    public static function home(User $user): string
    {
        $keys = array_column(self::for($user), 'key');
        $last = $user->last_panel;

        if ($last && in_array($last, $keys, true)) {
            return self::HOME[$last];
        }

        return self::HOME[self::WORKSPACE];
    }
}
