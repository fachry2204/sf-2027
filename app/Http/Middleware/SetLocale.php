<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the visitor's chosen UI language for this request.
 *
 * The choice lives in the "locale" cookie, which only LocaleController writes
 * (encrypted, like every cookie in the web group). An absent or unknown value
 * means config('app.ui_locale'), Indonesian. Mail, notifications and the console keep config('app.locale').
 *
 * Carbon follows App::setLocale through Carbon's own Laravel service provider,
 * so dates (diffForHumans, translatedFormat) switch with it.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    /** @var list<string> */
    public const SUPPORTED = ['en', 'id'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie(self::COOKIE);

        App::setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : config('app.ui_locale'));

        return $next($request);
    }
}
