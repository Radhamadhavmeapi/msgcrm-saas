<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Agent = 'agent';
    case Viewer = 'viewer';

    /** Owner and admin manage the workspace and its members. */
    public function canManage(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }

    /** Owner, admin and manager see every number unmasked; agents and viewers can be limited (numbers, branch, masking). */
    public function fullAccess(): bool
    {
        return $this === self::Owner || $this === self::Admin || $this === self::Manager;
    }

    /** Roles that can be given by invitation or role change (ownership is never handed out this way). */
    public static function assignable(): array
    {
        return [self::Admin->value, self::Manager->value, self::Agent->value, self::Viewer->value];
    }
}
