<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Only the real domain may appear in search engines; copies such as newcp.soundfresh.id may not. */
class NoIndexOffProduction
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! in_array($request->getHost(), ['soundfresh.id', 'www.soundfresh.id'], true)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
