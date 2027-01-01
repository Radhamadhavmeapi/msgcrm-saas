<?php

namespace App\Support\Security;

use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Branding\Brand;
use App\Support\Marketing\SpamChecks;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in / sign-up / password-reset abuse protection (Admin → Settings → Security):
 *  - Cloudflare Turnstile on the login, register and forgot-password forms, on every host of ours (login.msgcrm.in,
 *    loginapi.msgcrm.in, …, and the /p/<slug> partner fallback on them). Only verified partner / white-label domains
 *    skip it (the widget is registered for msgcrm.in) and rely on the limits below.
 *  - Sign-ups: at most 3 per IP a day. A passed challenge is recorded on the account (users.turnstile_passed_at):
 *    until the email is verified and the challenge passed, the account cannot connect numbers, send or use the API.
 *  - Reset links: at most 3 per email and 10 per IP an hour; past that the form answers exactly as if a link was sent.
 *  - Failed sign-ins: 5 wrong passwords for one account from one IP lock that pair for 15 minutes.
 *  - Limits hit → one "Security: attack detected" admin alert per IP and kind an hour.
 */
class AuthShield
{
    public const TOKEN_FIELD = 'cf-turnstile-response';

    /** The Turnstile site key for this request's form, or null when the check is off here. */
    public static function siteKey(Request $request): ?string
    {
        return self::configured() && ! self::partnerDomain() ? trim((string) Settings::get('security.turnstile_site_key')) : null;
    }

    /** Turnstile switched on, with a site key and a secret. Off = nobody has to pass it (accounts are not held back). */
    public static function configured(): bool
    {
        return (bool) Settings::get('security.turnstile_enabled')
            && trim((string) Settings::get('security.turnstile_site_key')) !== ''
            && (string) Settings::get('marketing.turnstile_secret') !== '';
    }

    /** The request came in on a verified partner / white-label domain (not the /p/<slug> fallback on our own hosts). */
    public static function partnerDomain(): bool
    {
        $brand = app(Brand::class);

        return $brand->reseller !== null && ! $brand->fallback;
    }

    /**
     * Stops a form post without a passing Turnstile token. Cloudflare unreachable: let it through (the limits still
     * apply) but the account is not marked as having passed. Returns passed | skipped | unavailable.
     */
    public static function verifyChallenge(Request $request): string
    {
        if (self::siteKey($request) === null) {
            return 'skipped';
        }
        $result = SpamChecks::turnstile((string) $request->input(self::TOKEN_FIELD), $request->ip(), [Str::lower($request->getHost())]);
        if ($result === 'failed') {
            throw ValidationException::withMessages(['captcha' => __('Please complete the security check and try again.')]);
        }
        if ($result === 'passed') {
            $request->attributes->set('turnstile_passed', true);

            return 'passed';
        }

        return 'unavailable';
    }

    /** Sign-ups from this IP today are under the limit (Admin → Settings → Security). Over it: alert and refuse. */
    public static function signupAllowed(Request $request): bool
    {
        $ip = (string) $request->ip();
        $max = max(1, (int) Settings::get('security.signups_per_ip_day'));
        if (! RateLimiter::tooManyAttempts('signup-ip|'.$ip, $max)) {
            return true;
        }
        self::attack('signup', $ip, __('Sign-ups over the limit'), __(':ip tried to create more than :max accounts today; refused.', ['ip' => $ip, 'max' => $max]));

        return false;
    }

    /** Counts a created account against its IP's daily sign-up limit. */
    public static function signupCounted(?string $ip): void
    {
        RateLimiter::hit('signup-ip|'.$ip, 86400);
    }

    /** Counts a reset-link request; false = over a limit (answer as if sent, send nothing). */
    public static function resetAllowed(Request $request): bool
    {
        $email = Str::lower(trim((string) $request->input('email')));
        $ip = (string) $request->ip();
        $byEmail = 'pw-reset-email|'.sha1($email);
        $byIp = 'pw-reset-ip|'.$ip;
        $perEmail = max(1, (int) Settings::get('security.reset_per_email_hour'));
        $perIp = max(1, (int) Settings::get('security.reset_per_ip_hour'));

        if (RateLimiter::tooManyAttempts($byIp, $perIp) || ($email !== '' && RateLimiter::tooManyAttempts($byEmail, $perEmail))) {
            self::attack('reset', $ip, __('Password-reset requests over the limit'),
                __('Reset links for :email from :ip were refused (limit :email_limit per email, :ip_limit per IP an hour). The form still says a link was sent.',
                    ['email' => $email ?: '—', 'ip' => $ip, 'email_limit' => $perEmail, 'ip_limit' => $perIp]));

            return false;
        }
        RateLimiter::hit($byIp, 3600);
        if ($email !== '') {
            RateLimiter::hit($byEmail, 3600);
        }

        return true;
    }

    /** Minutes this account + IP must still wait, 0 when it may try. */
    public static function lockedMinutes(string $email, ?string $ip): int
    {
        $key = self::lockKey($email, $ip);

        return RateLimiter::tooManyAttempts($key, self::maxFails()) ? (int) ceil(RateLimiter::availableIn($key) / 60) : 0;
    }

    public static function loginFailed(string $email, ?string $ip): void
    {
        $key = self::lockKey($email, $ip);
        RateLimiter::hit($key, self::lockMinutes() * 60);
        if (RateLimiter::attempts($key) === self::maxFails()) {
            self::attack('lockout', (string) $ip, __('Sign-in locked after repeated wrong passwords'),
                __(':count wrong passwords for :email from :ip: that account is locked for this IP for :minutes minutes.',
                    ['count' => self::maxFails(), 'email' => Str::lower($email), 'ip' => $ip, 'minutes' => self::lockMinutes()]));
        }
    }

    public static function loginSucceeded(string $email, ?string $ip): void
    {
        RateLimiter::clear(self::lockKey($email, $ip));
    }

    public static function lockoutError(int $minutes): ValidationException
    {
        return ValidationException::withMessages(['email' => trans_choice('Too many failed sign-in attempts. Try again in :count minute.|Too many failed sign-in attempts. Try again in :count minutes.', $minutes, ['count' => $minutes])]);
    }

    /** "Security: attack detected", at most once per kind and IP an hour. */
    public static function attack(string $kind, string $ip, string $what, string $detail): void
    {
        if (! Cache::add('security-alert:'.$kind.':'.$ip, 1, 3600)) {
            return;
        }
        AdminAlerts::fire('security_attack', ['what' => $what, 'detail' => $detail, 'ip' => $ip],
            [[__('What'), $what], [__('IP'), $ip], [__('Country'), GeoIp::country($ip) ?? '—'], [__('When'), Time::admin(now(), true)]],
            '/admin/audit-logs', ['urgent' => true, 'tag' => 'security-'.$kind.'-'.$ip]);
    }

    private static function lockKey(string $email, ?string $ip): string
    {
        return 'auth-lock|'.sha1(Str::lower(trim($email))).'|'.$ip;
    }

    private static function maxFails(): int
    {
        return max(1, (int) Settings::get('security.lockout_attempts'));
    }

    private static function lockMinutes(): int
    {
        return max(1, (int) Settings::get('security.lockout_minutes'));
    }
}
