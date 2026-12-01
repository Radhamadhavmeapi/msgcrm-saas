<?php

namespace App\Providers;

use App\Support\Audit;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // Horizon dashboard (/horizon): super admins only, and not while impersonating.
        Gate::define('viewHorizon', fn ($user = null) => (bool) $user?->is_super_admin
            && ! request()->session()->has(Audit::IMPERSONATOR_SESSION_KEY));
    }
}
