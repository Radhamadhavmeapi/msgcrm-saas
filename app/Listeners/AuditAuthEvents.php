<?php

namespace App\Listeners;

use App\Models\LoginEvent;
use App\Models\User;
use App\Notifications\SecurityNotification;
use App\Support\Admin\ClientInfo;
use App\Support\Audit;
use App\Support\Security\GeoIp;
use App\Support\Security\SecurityNotices;
use App\Support\Security\SecurityStats;
use App\Support\Time;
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
            Login::class => function (Login $e) {
                $this->log('auth.login', $e->user, ['remember' => $e->remember]);
                SecurityStats::hit('login_ok');
                $this->newDevice($e->user);
                $this->adminFromNewPlace($e->user);
                $this->history($e->user, true);
            },
            Logout::class => fn (Logout $e) => $e->user ? $this->log('auth.logout', $e->user) : null,
            Failed::class => function (Failed $e) {
                SecurityStats::hit('login_failed');
                Audit::log('auth.failed', $e->user instanceof User ? $e->user : null, ['email' => Str::lower((string) ($e->credentials['email'] ?? ''))], actor: null);
                $this->history($e->user, false);
            },
            Lockout::class => fn (Lockout $e) => Audit::log('auth.lockout', null, [
                'email' => Str::lower((string) $e->request->input('email')),
            ], actor: null),
            Registered::class => fn (Registered $e) => $this->log('auth.registered', $e->user),
            Verified::class => fn (Verified $e) => $this->log('auth.email_verified', $e->user),
            PasswordReset::class => function (PasswordReset $e) {
                $this->log('auth.password_reset', $e->user);
                rescue(fn () => $e->user->notify(new SecurityNotification(__('Your password was changed'), __('The password of your account was reset at :time.', ['time' => Time::admin(now(), true)]))), report: true);
            },
            TwoFactorAuthenticationEnabled::class => fn ($e) => $this->log('security.2fa_enabled', $e->user),
            TwoFactorAuthenticationConfirmed::class => fn ($e) => $this->log('security.2fa_confirmed', $e->user),
            TwoFactorAuthenticationDisabled::class => fn ($e) => $this->log('security.2fa_disabled', $e->user),
            RecoveryCodesGenerated::class => fn ($e) => $this->log('security.recovery_codes_generated', $e->user),
        ];
    }

    /** "New login" notice: a sign-in from a device type not used in the last 90 days (never on the first login, never for impersonation). */
    private function newDevice(mixed $user): void
    {
        if (! $user instanceof User || ! app()->bound('request')) {
            return;
        }
        $r = request();
        if ($r->hasSession() && $r->session()->get(Audit::IMPERSONATOR_SESSION_KEY)) {
            return;
        }
        $device = ClientInfo::device($r->userAgent());
        $past = LoginEvent::where('user_id', $user->id)->where('success', true)->whereNull('impersonated_by')->where('created_at', '>=', now()->subDays(90));
        if (! (clone $past)->exists() || (clone $past)->where('device', $device)->exists()) {
            return;
        }
        rescue(fn () => $user->notify(new SecurityNotification(__('New login to your account'), __('A new sign-in on :device from :place at :time.', [
            'device' => $device ?: __('an unknown device'), 'place' => trim(ClientInfo::location($r) ?: $r->ip()), 'time' => Time::admin(now(), true),
        ]))), report: true);
    }

    /**
     * "Security: admin sign-in from a new device or country" to the admin alert recipients. Compared with the admin's own
     * sign-ins of the last 180 days; never on an admin's first recorded sign-in, never for impersonation. A new country
     * only counts once earlier sign-ins have a country (recorded since 2027-01-01).
     */
    private function adminFromNewPlace(mixed $user): void
    {
        if (! $user instanceof User || ! ($user->is_super_admin || $user->admin_role_id !== null) || ! app()->bound('request')) {
            return;
        }
        $r = request();
        if ($r->hasSession() && $r->session()->get(Audit::IMPERSONATOR_SESSION_KEY)) {
            return;
        }
        $past = LoginEvent::where('user_id', $user->id)->where('success', true)->whereNull('impersonated_by')->where('created_at', '>=', now()->subDays(180));
        if (! (clone $past)->exists()) {
            return;
        }
        $device = ClientInfo::device($r->userAgent());
        $country = GeoIp::country($r->ip());
        $newDevice = ! (clone $past)->where('device', $device)->exists();
        $newCountry = $country !== null && (clone $past)->whereNotNull('country')->exists() && ! (clone $past)->where('country', $country)->exists();
        if (! $newDevice && ! $newCountry) {
            return;
        }
        $why = match (true) {
            $newDevice && $newCountry => __('a new device and country'),
            $newDevice => __('a new device'),
            default => __('a new country'),
        };
        SecurityNotices::raise('security_admin_login', __('Admin sign-in from :why', ['why' => $why]), "{$user->name} ({$user->email}): {$device}, ".($country ?? '—').', '.$r->ip(), $user, (string) $r->ip(),
            ['name' => $user->name, 'email' => $user->email, 'why' => $why, 'device' => $device, 'country' => $country ?? __('unknown country'), 'ip' => (string) $r->ip()],
            [[__('Admin'), $user->name.' · '.$user->email], [__('Device'), $device], [__('Country'), $country ?? '—'], [__('IP'), (string) $r->ip()], [__('When'), Time::admin(now(), true)]],
            '/admin/users/'.$user->id);
    }

    /** Login history shown on the admin user page (IP, device, rough location). */
    private function history(mixed $user, bool $success): void
    {
        if (! $user instanceof User || ! app()->bound('request')) {
            return;
        }
        $r = request();
        LoginEvent::create([
            'user_id' => $user->id, 'ip' => $r->ip(), 'user_agent' => mb_substr((string) $r->userAgent(), 0, 500),
            'device' => ClientInfo::device($r->userAgent()), 'location' => ClientInfo::location($r), 'country' => GeoIp::country($r->ip()), 'success' => $success,
            'impersonated_by' => $r->hasSession() ? $r->session()->get(Audit::IMPERSONATOR_SESSION_KEY) : null,
        ]);
    }

    private function log(string $action, mixed $user, array $metadata = []): void
    {
        if ($user instanceof User) {
            Audit::log($action, $user, $metadata, actor: $user);
        }
    }
}
