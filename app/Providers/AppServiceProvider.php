<?php

namespace App\Providers;

use App\Listeners\AuditAuthEvents;
use App\Services\WhatsAppEngine;
use App\Support\Branding\Brand;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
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
