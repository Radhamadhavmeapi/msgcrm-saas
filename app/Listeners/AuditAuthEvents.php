<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/**
 * Authentication and account-security events into audit_logs.
 */
class AuditAuthEvents
{
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => fn (Login $e) => $this->log('auth.login', $e->user, ['remember' => $e->remember]),
            Logout::class => fn (Logout $e) => $e->user ? $this->log('auth.logout', $e->user) : null,
            Failed::class => fn (Failed $e) => Audit::log('auth.failed', $e->user instanceof User ? $e->user : null, [
                'email' => Str::lower((string) ($e->credentials['email'] ?? '')),
            ], actor: null),
            Lockout::class => fn (Lockout $e) => Audit::log('auth.lockout', null, [
                'email' => Str::lower((string) $e->request->input('email')),
            ], actor: null),
            Registered::class => fn (Registered $e) => $this->log('auth.registered', $e->user),
            Verified::class => fn (Verified $e) => $this->log('auth.email_verified', $e->user),
            PasswordReset::class => fn (PasswordReset $e) => $this->log('auth.password_reset', $e->user),
            TwoFactorAuthenticationEnabled::class => fn ($e) => $this->log('security.2fa_enabled', $e->user),
            TwoFactorAuthenticationConfirmed::class => fn ($e) => $this->log('security.2fa_confirmed', $e->user),
            TwoFactorAuthenticationDisabled::class => fn ($e) => $this->log('security.2fa_disabled', $e->user),
            RecoveryCodesGenerated::class => fn ($e) => $this->log('security.recovery_codes_generated', $e->user),
        ];
    }

    private function log(string $action, mixed $user, array $metadata = []): void
    {
        if ($user instanceof User) {
            Audit::log($action, $user, $metadata, actor: $user);
        }
    }
}
