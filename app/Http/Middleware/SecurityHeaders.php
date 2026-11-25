<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers every page should carry (review 7, security M2). They cost nothing and are the ones a
 * reviewer looks for: no framing (clickjacking an HR button), no MIME sniffing, no referrer to
 * other sites, no camera or location, and HSTS once the site really is on https.
 * No Content-Security-Policy yet: Livewire and Alpine need 'unsafe-eval' unless the CSP build is
 * used, so a policy that is really worth something is its own piece of work.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->isSecure()) {
            // A year, and only over https: on http it would be ignored anyway, and in local
            // development it would pin the .test domain to https in the browser.
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
