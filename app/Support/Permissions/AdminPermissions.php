<?php

namespace App\Support\Permissions;

use App\Models\User;

/**
 * Platform admin permissions. Super admins can do everything. Sub-admins get an admin role
 * (admin_roles) holding "module.view" / "module.manage" entries; manage includes view. Some areas
 * stay with super admins only: admin roles and promotions, impersonation.
 */
class AdminPermissions
{
    public const MODULES = [
        'overview' => 'Overview', 'users' => 'Users', 'workspaces' => 'Workspaces', 'resellers' => 'Resellers', 'numbers' => 'Numbers',
        'plans' => 'Plans', 'payments' => 'Payments & invoices', 'coupons' => 'Coupons', 'announcements' => 'Announcements',
        'gallery' => 'Template gallery', 'help' => 'Help centre', 'marketing' => 'Marketing leads', 'partners' => 'Partners', 'settings' => 'Settings', 'audit' => 'Audit logs', 'system' => 'System',
        'revenue' => 'Revenue reports', 'support' => 'Support tickets', 'safety' => 'Abuse & safety',
    ];

    /** Route name (after "admin.") prefix => module; null = super admin only. */
    public const ROUTES = [
        'overview' => 'overview', 'users' => 'users', 'workspaces' => 'workspaces', 'resellers' => 'resellers', 'numbers' => 'numbers',
        'plans' => 'plans', 'payments' => 'payments', 'invoices' => 'payments', 'coupons' => 'coupons', 'announcements' => 'announcements',
        'gallery' => 'gallery', 'help-centre' => 'help', 'marketing-leads' => 'marketing', 'followups' => 'marketing', 'partners' => 'partners', 'partner-plans' => 'partners', 'settings' => 'settings', 'audit-logs' => 'audit', 'system' => 'system', 'roles' => null, 'admins' => null,
        'subscriptions' => 'payments', 'revenue' => 'revenue', 'tickets' => 'support', 'canned-replies' => 'support', 'changelog' => 'announcements',
        'abuse' => 'safety', 'backups' => null, 'admin-alerts' => null, 'app-releases' => null, 'episodes' => null, 'security' => null, 'search' => 'overview',
    ];

    /** Routes that are super-admin only even inside a grantable module. */
    public const SUPER_ONLY = ['admin.users.impersonate', 'admin.users.platform-role', 'admin.users.reseller', 'admin.users.reseller.revoke', 'admin.resellers.ledger'];

    /** @return list<string> every grantable permission, e.g. users.view, users.manage */
    public static function all(): array
    {
        return collect(array_keys(self::MODULES))->flatMap(fn ($m) => ["{$m}.view", "{$m}.manage"])->all();
    }

    public static function can(?User $user, string $module, string $ability = 'view'): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }
        $perms = $user->adminRole?->permissions ?? [];

        return in_array("{$module}.manage", $perms, true) || ($ability === 'view' && in_array("{$module}.view", $perms, true));
    }

    /** @return array{0: ?string, 1: string}|null [module|null (super only), ability] for an admin route */
    public static function forRoute(?string $name, string $method): ?array
    {
        if (! $name || ! str_starts_with($name, 'admin.')) {
            return null;
        }
        $ability = in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true) || in_array($name, ['admin.settings.preview', 'admin.help-centre.preview'], true) ? 'view' : 'manage';
        if (in_array($name, self::SUPER_ONLY, true)) {
            return [null, $ability];
        }
        $prefix = strtok(substr($name, 6), '.');

        return array_key_exists($prefix, self::ROUTES) ? [self::ROUTES[$prefix], $ability] : [null, $ability];
    }

    /** @return array<string, 'view'|'manage'> module => level, for the UI */
    public static function levels(?User $user): array
    {
        $out = [];
        foreach (array_keys(self::MODULES) as $m) {
            if (self::can($user, $m, 'manage')) {
                $out[$m] = 'manage';
            } elseif (self::can($user, $m)) {
                $out[$m] = 'view';
            }
        }

        return $out;
    }
}
