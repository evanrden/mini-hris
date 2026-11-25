<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a public demo the logins are shared, so one visitor must not be able to change the password,
 * turn on two-factor or add a passkey: that would lock everyone else out until someone fixes the
 * database by hand (review 7, security B2).
 *
 * These are Fortify's and Laravel Passkeys' own routes, so the check lives in middleware on the
 * whole web group instead of in a controller. The Livewire settings pages check
 * User::isDemoLogin() themselves, because they all post to /livewire/update.
 */
class DemoLoginIsReadOnly
{
    /** Account routes of Fortify and Laravel Passkeys. Only unsafe methods are blocked. */
    private const PATHS = [
        'user/two-factor-authentication',
        'user/confirmed-two-factor-authentication',
        'user/two-factor-recovery-codes',
        'user/passkeys',
        'user/passkeys/*',
        'passkeys/confirm',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $request->user()?->isDemoLogin() && $request->is(...self::PATHS)) {
            abort(403, 'This is a shared demo login: its password, two-factor and passkeys can\'t be changed.');
        }

        return $next($request);
    }
}
