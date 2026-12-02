<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Agent = 'agent';
    case Viewer = 'viewer';

    /** Owner and admin manage the workspace and its members. */
    public function canManage(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }

    /** Roles that can be given by invitation or role change (ownership is never handed out this way). */
    public static function assignable(): array
    {
        return [self::Admin->value, self::Agent->value, self::Viewer->value];
    }
}
