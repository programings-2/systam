<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\AddRequestId;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\ResolvePortalContext;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddRequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->removeFromGroup('api', \Illuminate\Routing\Middleware\SubstituteBindings::class);
        $middleware->alias([
            'tenant' => ResolveTenantContext::class,
            'portal' => ResolvePortalContext::class,
            'perm' => EnsurePermission::class,
            'subscription' => EnsureSubscriptionActive::class,
            'platform' => EnsurePlatformStaff::class,
            'bindings' => \Illuminate\Routing\Middleware\SubstituteBindings::class,
            'feature' => EnsureFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (Throwable $e, Request $request) => ApiExceptionRenderer::render($e, $request));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
