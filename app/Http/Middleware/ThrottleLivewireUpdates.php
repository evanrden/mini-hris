<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * A rate limit on Livewire's update endpoint, wherever it lives (review 8, security H2).
 *
 * `Livewire::setUpdateRoute()` adds a route with our throttle, but Livewire's own obfuscated
 * default route stays registered without one, and the page's JavaScript config names it, so the
 * limit was one route rewrite away from being skipped. This sits in the `web` group instead and
 * only counts the Livewire requests, so a normal page view is never slowed down.
 */
class ThrottleLivewireUpdates
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasHeader('X-Livewire')) {
            return $next($request);
        }

        return app(ThrottleRequests::class)->handle($request, $next, 'livewire-updates');
    }
}
