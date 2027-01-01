<?php

namespace App\Observers;

use App\Models\User;
use App\Support\Security\SecurityNotices;
use App\Support\Time;

/** Instant Security alerts on account changes: a new admin, and an admin's email changed. */
class UserSecurityObserver
{
    /** Tests switch this off (tests/TestCase.php) so creating admin fixtures does not raise alerts; the security tests turn it on. */
    public static bool $quiet = false;

    public function created(User $user): void
    {
        if (self::$quiet) {
            return;
        }
        if ($user->isPlatformAdmin()) {
            $this->newAdmin($user);
        }
    }

    public function updated(User $user): void
    {
        if (self::$quiet) {
            return;
        }
        if (($user->wasChanged('is_super_admin') || $user->wasChanged('admin_role_id')) && $user->isPlatformAdmin() && ! $this->wasAdmin($user)) {
            $this->newAdmin($user);
        }
        if ($user->wasChanged('email') && ($user->isPlatformAdmin() || $this->wasAdmin($user))) {
            $old = (string) $user->getOriginal('email');
            $ip = app()->bound('request') ? (string) request()->ip() : null;
            SecurityNotices::raise('security_admin_email_changed', __('Admin email changed'), "{$user->name}: {$old} → {$user->email}", $user, $ip,
                ['name' => $user->name, 'old' => $old, 'new' => $user->email, 'by' => $this->actor(), 'ip' => $ip ?? '—'],
                [[__('Admin'), $user->name], [__('Old email'), $old], [__('New email'), $user->email], [__('Changed by'), $this->actor()], [__('When'), Time::admin(now(), true)]],
                '/admin/users/'.$user->id);
        }
    }

    private function newAdmin(User $user): void
    {
        $role = $user->is_super_admin ? __('Super admin') : __('Sub-admin (role #:id)', ['id' => $user->admin_role_id]);
        $ip = app()->bound('request') ? (string) request()->ip() : null;
        SecurityNotices::raise('security_new_admin', __('New admin user'), "{$user->name} ({$user->email}) · {$role} · by {$this->actor()}", $user, $ip,
            ['name' => $user->name, 'email' => $user->email, 'role' => $role, 'by' => $this->actor()],
            [[__('Admin'), $user->name.' · '.$user->email], [__('Role'), $role], [__('Added by'), $this->actor()], [__('When'), Time::admin(now(), true)]],
            '/admin/users/'.$user->id);
    }

    private function wasAdmin(User $user): bool
    {
        return (bool) $user->getOriginal('is_super_admin') || $user->getOriginal('admin_role_id') !== null;
    }

    private function actor(): string
    {
        $a = auth()->user();

        return $a ? "{$a->name} ({$a->email})" : __('system / console');
    }
}
