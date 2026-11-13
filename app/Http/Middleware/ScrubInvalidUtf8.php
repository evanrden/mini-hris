<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces broken (non-UTF-8) bytes in the query string, e.g. /employees?search=%FF.
 * Livewire puts URL values like the search text into the page as JSON, and invalid UTF-8
 * made that fail with a server error. A hand-edited or badly copied link should just work.
 */
class ScrubInvalidUtf8
{
    public function handle(Request $request, Closure $next): Response
    {
        $clean = function (mixed $value) use (&$clean): mixed {
            if (is_array($value)) {
                return array_map($clean, $value);
            }

            return is_string($value) && ! mb_check_encoding($value, 'UTF-8') ? mb_scrub($value, 'UTF-8') : $value;
        };

        $request->query->replace($clean($request->query->all()));

        return $next($request);
    }
}
