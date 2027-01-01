<?php

use App\Http\Controllers\AppDownloadController;
use App\Http\Middleware\AdminSecurity;
use App\Http\Middleware\Api\RequireScope;
use App\Http\Middleware\EnsureNotImpersonating;
use App\Http\Middleware\EnsureReseller;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureWorkspace;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutSuspendedUsers;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\ProtectAuthForms;
use App\Http\Middleware\RegistrationGate;
use App\Http\Middleware\RememberPanel;
use App\Http\Middleware\RequirePlanFeature;
use App\Http\Middleware\ResolveBrand;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleAuthForms;
use App\Http\Middleware\TrackSession;
use App\Http\Middleware\WorkspaceReadOnly;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        // Engine callbacks: outside the web group (no session/CSRF), HMAC-authenticated.
        then: function () {
            Route::group([], base_path('routes/internal.php'));
            // Marketing site endpoints (POST /api/public/leads): own CORS allowlist, no session.
            Route::prefix('api/public')->middleware('api')->group(base_path('routes/public-api.php'));
            // Android app: update check (public) and CI upload of a built APK as a draft (bearer token).
            Route::prefix('api/app')->middleware('api')->group(function () {
                Route::get('latest', [AppDownloadController::class, 'latest'])->middleware('throttle:120,1')->name('app.latest');
                Route::post('releases', [AppDownloadController::class, 'upload'])->middleware('throttle:10,1')->name('app.releases.upload');
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'partner_brand']);

        $middleware->alias([
            'workspace' => EnsureWorkspace::class,
            'reseller' => EnsureReseller::class,
            'super-admin' => EnsureSuperAdmin::class,
            'not-impersonating' => EnsureNotImpersonating::class,
            'admin-security' => AdminSecurity::class,
            'api.scope' => RequireScope::class,
            'plan-feature' => RequirePlanFeature::class,
        ]);

        // Brand first: unknown hosts are rejected before sessions or auth run.
        $middleware->web(prepend: [
            ResolveBrand::class,
        ]);

        $middleware->web(append: [
            SecurityHeaders::class,
            ThrottleAuthForms::class,
            ProtectAuthForms::class,
            LogoutSuspendedUsers::class,
            SetLocale::class,
            ResolveWorkspace::class,
            WorkspaceReadOnly::class,
            RegistrationGate::class,
            MaintenanceMode::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            RememberPanel::class,
            TrackSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API: one consistent error shape {"error": {"code", "message", "details"?}}.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            [$status, $code, $message, $details] = match (true) {
                $e instanceof ValidationException => [422, 'validation_failed', 'The request is invalid.', $e->errors()],
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [404, 'not_found', 'Not found.', null],
                $e instanceof AuthenticationException => [401, 'unauthenticated', 'Authentication required.', null],
                $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => [403, 'forbidden', 'Not allowed.', null],
                $e instanceof ThrottleRequestsException => [429, 'rate_limited', 'Too many requests.', null],
                $e instanceof MethodNotAllowedHttpException => [405, 'method_not_allowed', 'Method not allowed.', null],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'http_error', $e->getMessage() ?: 'Error.', null],
                default => [500, 'server_error', 'Something went wrong.', null],
            };

            return response()->json(['error' => array_filter(['code' => $code, 'message' => $message, 'details' => $details], fn ($v) => $v !== null)], $status);
        });
    })->create();
