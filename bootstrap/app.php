<?php

declare(strict_types=1);

use App\Http\Middleware\ClearSentryTenantTags;
use App\Http\Middleware\EnsurePermissionsVersion;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsurePlatformTwoFactor;
use App\Http\Middleware\EnsureShopAccess;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\SentryExceptionPolicy;
use App\Support\SentryExceptionReporter;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            ClearSentryTenantTags::class,
            SetLocale::class,
            EnsurePermissionsVersion::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('platform') || $request->is('platform/*')) {
                return route('admin.login');
            }

            return route('login');
        });

        $middleware->alias([
            'tenant.resolve' => ResolveTenant::class,
            'shop.access' => EnsureShopAccess::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'platform.2fa' => EnsurePlatformTwoFactor::class,
            'verified' => EnsureEmailIsVerified::class,
        ]);

        $middleware->priority([
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthenticatesRequests::class,
            EnsurePermissionsVersion::class,
            ResolveTenant::class,
            EnsureShopAccess::class,
            SubstituteBindings::class,
            Authorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (Throwable $exception): ?bool {
            if (! SentryExceptionPolicy::shouldReport($exception)) {
                return false;
            }

            app(SentryExceptionReporter::class)->report($exception);

            return null;
        });
    })->create();
