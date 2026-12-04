<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Which proxies may say a request was https and who the visitor is (review 7, security B1).
 * Without this, a site behind Railway, Fly or an nginx TLS proxy builds http:// asset URLs that
 * the browser blocks on an https page, Livewire's signed upload URLs fail, and every visitor
 * shares the proxy's IP in the login limiter.
 *
 * The list is read per request from config/hris.php, so HRIS_TRUSTED_PROXIES can tighten it to
 * the local nginx on a VPS. It can't be set in bootstrap/app.php: that closure runs before the
 * config is loaded.
 *
 * Nothing is trusted unless it is configured. Trusting every proxy by default let anyone send
 * their own X-Forwarded-For and X-Forwarded-Proto, which decided the visitor's IP, whether the
 * request counted as https, and therefore the HSTS header (review 8, security H1).
 */
class TrustProxies extends Middleware
{
    /** @return array<int, string>|string|null */
    protected function proxies()
    {
        $proxies = trim((string) config('hris.trusted_proxies', ''));

        if ($proxies === '') {
            return null;
        }

        return $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies));
    }
}
