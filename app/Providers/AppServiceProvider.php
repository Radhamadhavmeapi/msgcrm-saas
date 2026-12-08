<?php

namespace App\Providers;

use App\Jobs\StartJourney;
use App\Listeners\AuditAuthEvents;
use App\Services\WhatsAppEngine;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Branding\Brand;
use App\Support\Marketing\LeadFunnel;
use App\Support\Settings\MailTemplates;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use App\Support\Team\MemberAccess;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request / job: the tenant every BelongsToWorkspace query is scoped to.
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scoped(MemberAccess::class);
        $this->app->scoped('safety.memo', fn () => new \ArrayObject);

        // Replaced per request by ResolveBrand; console commands and jobs use the platform brand.
        $this->app->scoped(Brand::class, fn () => Brand::platform());

        $this->app->singleton(WhatsAppEngine::class, fn () => new WhatsAppEngine(
            (string) config('msgsaas.engine.url'),
            (string) config('msgsaas.engine.secret'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Event::subscribe(AuditAuthEvents::class);

        // Platform settings (Admin -> Settings) override .env at runtime; queue workers re-apply
        // them before a job when they changed, so queued mail uses the current SMTP settings.
        // Never while building the config cache: that would freeze DB settings (incl. the decrypted
        // SMTP password) into bootstrap/cache/config.php. Runtime values always come from the DB.
        Settings::forgetLocal(); // never reuse a copy from a previous app instance (tests, Octane)
        if (! RuntimeConfig::buildingConfigCache()) {
            RuntimeConfig::apply();
        }
        Event::listen(JobProcessing::class, fn () => RuntimeConfig::refreshIfChanged());
        // Marketing-site leads that sign up: Meta "CompleteRegistration" (App\Support\Marketing\LeadFunnel).
        Event::listen(Registered::class, fn ($e) => rescue(fn () => LeadFunnel::onSignup($e->user)));
        // Admin alerts: new sign-up (with IP country and first-touch source) and e-mail verified.
        Event::listen(Registered::class, fn ($e) => rescue(fn () => PlatformEvents::signup($e->user)));
        // Customer journey: J1 welcome (Follow-ups → Journey), after the registration commits.
        Event::listen(Registered::class, fn ($e) => rescue(fn () => StartJourney::dispatch('signup', $e->user->id)->afterCommit()));
        Event::listen(Verified::class, fn ($e) => rescue(fn () => PlatformEvents::emailVerified($e->user)));

        // Transactional emails use the editable templates.
        VerifyEmail::toMailUsing(fn ($user, string $url) => MailTemplates::message('verification', [
            'name' => $user->name,
            'action_url' => $url,
        ]));
        ResetPassword::toMailUsing(fn ($user, string $token) => MailTemplates::message('password_reset', [
            'name' => $user->name,
            'action_url' => url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
            'expires_minutes' => config('auth.passwords.users.expire'),
        ]));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
