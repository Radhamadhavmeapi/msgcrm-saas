<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\PanelLoginResponse;
use App\Models\User;
use App\Support\Branding\Brand;
use App\Support\Partners\Referrals;
use App\Support\Security\AuthShield;
use App\Support\Security\GeoIp;
use App\Support\Security\SecurityNotices;
use App\Support\Settings\Settings;
use App\Support\Time;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // After login: the intended page, else the panel the user was last in (admin / reseller / workspace).
        $this->app->singleton(LoginResponse::class, PanelLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, PanelLoginResponse::class);

        // Forgot password answers the same whether or not the email has an account (or was throttled): no account discovery.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, fn ($app) => $app->make(SuccessfulPasswordResetLinkRequestResponse::class, ['status' => PasswordBroker::RESET_LINK_SENT]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // Who may sign in on this host: a reseller domain accepts only that reseller's accounts
        // (white-label: customers never see another brand). The platform host accepts everyone
        // (reseller customers may also sign in there). Suspended users are refused everywhere.
        // 5 wrong passwords for one account from one IP lock that pair for 15 minutes (App\Support\Security\AuthShield).
        Fortify::authenticateUsing(function (Request $request) {
            $email = Str::lower((string) $request->input('email'));
            if ($minutes = AuthShield::lockedMinutes($email, $request->ip())) {
                throw AuthShield::lockoutError($minutes);
            }
            $user = User::where('email', $email)->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                AuthShield::loginFailed($email, $request->ip());

                return null;
            }
            AuthShield::loginSucceeded($email, $request->ip());

            $brand = app(Brand::class);

            // The /p/<slug> fallback on the platform host shows a partner's brand but still lets anyone sign in.
            if (! $brand->isPlatform() && ! $brand->fallback && $user->reseller_id !== $brand->resellerId()) {
                return null;
            }

            if ($user->isSuspended()) {
                // Right password for a suspended account: someone has (or guessed) its credentials. Alert once an hour.
                if (Cache::add('security-suspended-login:'.$user->id, 1, 3600)) {
                    $ip = (string) $request->ip();
                    SecurityNotices::raise('security_suspended_login', __('Correct password for a suspended account'), "{$user->name} ({$user->email}) from {$ip}", $user, $ip,
                        ['name' => $user->name, 'email' => $user->email, 'ip' => $ip, 'country' => GeoIp::country($ip) ?? '—'],
                        [[__('Account'), $user->name.' · '.$user->email], [__('IP'), $ip], [__('Country'), GeoIp::country($ip) ?? '—'], [__('When'), Time::admin(now(), true)]],
                        '/admin/users/'.$user->id);
                }

                return null;
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'turnstileSiteKey' => AuthShield::siteKey($request),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
            'turnstileSiteKey' => AuthShield::siteKey($request),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        // ?ref=CODE (partner referral link) is kept in a 60-day cookie so it survives leaving and coming back.
        Fortify::registerView(function (Request $request) {
            $ref = strtoupper(substr((string) ($request->query('ref') ?: $request->cookie('ref')), 0, 16));
            if ($request->filled('ref') && Referrals::partnerForCode($ref)) {
                Cookie::queue('ref', $ref, 60 * 24 * 60);
            }
            // First touch for the "new sign-up" admin alert: UTM tags / referring site of the first visit (60 days).
            if (! $request->cookie('first_touch')) {
                $touch = array_filter([
                    ...collect(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'])->mapWithKeys(fn ($k) => [$k => mb_substr((string) $request->query($k), 0, 100)])->all(),
                    'referrer' => ($h = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST)) && $h !== $request->getHost() ? mb_substr($h, 0, 100) : null,
                ]);
                if ($touch) {
                    Cookie::queue('first_touch', json_encode($touch), 60 * 24 * 60);
                }
            }

            return Inertia::render('auth/register', [
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
                'referral' => preg_match('/^[A-Z0-9]{4,16}$/', $ref) ? $ref : null,
                'turnstileSiteKey' => AuthShield::siteKey($request),
            ]);
        });

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // 5 attempts per minute per email+IP, and 20 per minute per IP across all emails
        // (stops one IP from spraying many accounts).
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            // Limits are set in Admin -> Settings -> Security.
            return [
                Limit::perMinute(max(1, (int) Settings::get('security.login_attempts_per_email')))->by($throttleKey),
                Limit::perMinute(max(1, (int) Settings::get('security.login_attempts_per_ip')))->by('login-ip|'.$request->ip()),
            ];
        });

        // Sign-up and password-reset forms (applied by App\Http\Middleware\ThrottleAuthForms).
        RateLimiter::for('auth-forms', function (Request $request) {
            return Limit::perMinute(10)->by('auth-forms|'.$request->ip());
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
