<?php

use App\Http\Middleware\AdminSecurity;
use App\Http\Middleware\EnsureNotImpersonating;
use App\Http\Middleware\EnsureReseller;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureWorkspace;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutSuspendedUsers;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\RegistrationGate;
use App\Http\Middleware\ResolveBrand;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleAuthForms;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        // Engine callbacks: outside the web group (no session/CSRF), HMAC-authenticated.
        then: fn () => Route::group([], base_path('routes/internal.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'workspace' => EnsureWorkspace::class,
            'reseller' => EnsureReseller::class,
            'super-admin' => EnsureSuperAdmin::class,
            'not-impersonating' => EnsureNotImpersonating::class,
            'admin-security' => AdminSecurity::class,
        ]);

        // Brand first: unknown hosts are rejected before sessions or auth run.
        $middleware->web(prepend: [
            ResolveBrand::class,
        ]);

        $middleware->web(append: [
            ThrottleAuthForms::class,
            LogoutSuspendedUsers::class,
            SetLocale::class,
            ResolveWorkspace::class,
            RegistrationGate::class,
            MaintenanceMode::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
