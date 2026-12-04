<?php

use App\Http\Middleware\DemoLoginIsReadOnly;
use App\Http\Middleware\ScrubInvalidUtf8;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleLivewireUpdates;
use App\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies as FrameworkTrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Our own TrustProxies instead of the framework's: it reads the list from config/hris.php
        // per request, which bootstrap/app.php can't do (this closure runs before the config is
        // loaded). The framework's copy resets the trusted proxies, so it has to be replaced,
        // not prepended (review 7, security B1).
        $middleware->replace(FrameworkTrustProxies::class, TrustProxies::class);
        $middleware->web(append: [
            ScrubInvalidUtf8::class,
            SecurityHeaders::class,
            DemoLoginIsReadOnly::class,
            ThrottleLivewireUpdates::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
