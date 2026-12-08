<?php

namespace App\Support\Permissions;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

/**
 * Per-module permissions inside a workspace. Each role has a level per module: "manage" (includes
 * view), "view" or none. Owners always manage everything; owners may adjust the admin, agent and
 * viewer columns (workspaces.role_permissions). The workspace middleware enforces the level for every
 * route (GET = view, anything else = manage); controllers keep their finer checks on top.
 */
class WorkspacePermissions
{
    public const VIEW = 'view';

    public const MANAGE = 'manage';

    /** module => label (translated in the UI). */
    public const MODULES = [
        'numbers' => 'Numbers', 'contacts' => 'Contacts', 'pipeline' => 'Pipeline & deals', 'templates' => 'Templates & media', 'quick_send' => 'Quick Send',
        'campaigns' => 'Campaigns', 'inbox' => 'Live Chat', 'groups' => 'Groups & channels', 'links' => 'Links & QR', 'automation' => 'Automation',
        'flows' => 'Chatbot flows', 'ai' => 'AI', 'reports' => 'Reports', 'developer' => 'Developer API', 'integrations' => 'Integrations',
        'billing' => 'Billing', 'settings' => 'Workspace & team',
    ];

    /** Roles whose columns the owner can adjust. */
    public const EDITABLE_ROLES = ['admin', 'manager', 'agent', 'viewer'];

    /** Default levels per role (owner: manage everything). */
    public const DEFAULTS = [
        'admin' => ['*' => self::MANAGE, 'billing' => null], // billing stays with the owner unless granted
        // Manager: everything except billing; team members and roles stay with owner/admin (WorkspaceRole::canManage).
        'manager' => ['*' => self::MANAGE, 'billing' => null],
        // Agent: Live Chat + contacts only (and only on their numbers, see Support\Team\MemberAccess).
        'agent' => ['*' => null, 'inbox' => self::MANAGE, 'contacts' => self::MANAGE],
        'viewer' => ['*' => self::VIEW, 'developer' => null, 'integrations' => null, 'billing' => null, 'reports' => null],
    ];

    /** Route name prefix => module. Routes not listed (dashboard, help...) need only membership. */
    public const ROUTES = [
        'numbers' => 'numbers', 'warmups' => 'numbers', 'contacts' => 'contacts', 'templates' => 'templates', 'media' => 'templates',
        'quick-send' => 'quick_send', 'campaigns' => 'campaigns', 'inbox' => 'inbox', 'groups' => 'groups', 'group-posts' => 'groups', 'channels' => 'groups', 'channel-posts' => 'groups',
        'links' => 'links', 'chat-links' => 'links', 'chat-widgets' => 'links', 'chat-forms' => 'links', 'automation' => 'automation',
        'flows' => 'flows', 'ai' => 'ai', 'reports' => 'reports', 'developer' => 'developer', 'integrations' => 'integrations',
        'billing' => 'billing', 'pipeline' => 'pipeline', 'deals' => 'pipeline', 'products' => 'pipeline', 'pipelines' => 'pipeline', 'crm' => 'pipeline',
        'companies' => 'contacts', 'tasks' => 'contacts', 'messaging' => 'contacts', 'workspace' => 'settings', 'business' => 'settings', 'whatsapp-settings' => 'settings', 'sending-safety' => 'settings', 'members' => 'settings', 'invitations' => 'settings', 'roles' => 'settings', 'team' => 'settings', 'branches' => 'settings', 'safety-settings' => 'settings',
    ];

    /** Requests that only read although they are not GET (previews, calculations). */
    public const READS = ['billing.quote', 'campaigns.estimate', 'flows.simulate', 'inbox.ai-suggest', 'inbox.translate', 'automation.test', 'messaging.preview'];

    /** @return array<string, 'manage'|'view'|null> module => level for a role in a workspace. */
    public static function matrix(Workspace $workspace, WorkspaceRole|string $role): array
    {
        $role = $role instanceof WorkspaceRole ? $role->value : $role;

        if ($role === WorkspaceRole::Owner->value) {
            return array_fill_keys(array_keys(self::MODULES), self::MANAGE);
        }

        $defaults = self::DEFAULTS[$role] ?? [];
        $custom = ($workspace->role_permissions ?? [])[$role] ?? [];
        $out = [];
        foreach (array_keys(self::MODULES) as $m) {
            $level = array_key_exists($m, $custom) ? $custom[$m] : (array_key_exists($m, $defaults) ? $defaults[$m] : ($defaults['*'] ?? null));
            $out[$m] = in_array($level, [self::VIEW, self::MANAGE], true) ? $level : null;
        }

        return $out;
    }

    public static function can(User $user, Workspace $workspace, string $module, string $ability = self::VIEW): bool
    {
        $role = $user->roleIn($workspace);
        if (! $role) {
            return false;
        }
        $level = self::matrix($workspace, $role)[$module] ?? null;

        return $ability === self::VIEW ? $level !== null : $level === self::MANAGE;
    }

    /** Module + ability a route needs, or null when membership is enough. */
    public static function forRoute(?string $name, string $method): ?array
    {
        if (! $name) {
            return null;
        }
        $module = self::ROUTES[strtok($name, '.')] ?? null;
        if (! $module) {
            return null;
        }
        $read = in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true) || in_array($name, self::READS, true);

        return [$module, $read ? self::VIEW : self::MANAGE];
    }

    /** Validated custom matrix from the roles form; owner is never stored. */
    public static function sanitize(array $input): array
    {
        $out = [];
        foreach (self::EDITABLE_ROLES as $role) {
            foreach (array_keys(self::MODULES) as $m) {
                $level = $input[$role][$m] ?? null;
                $out[$role][$m] = in_array($level, [self::VIEW, self::MANAGE], true) ? $level : null;
            }
        }

        return $out;
    }
}
