<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web/public.php',
            __DIR__.'/../routes/web/admin.php',
            __DIR__.'/../routes/web/customer.php',
            __DIR__.'/../routes/web/v2/web.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(\App\Http\Middleware\NoIndexOffProduction::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Marks a request as served by the v2 admin surface. Admin behaviour is a
        // property of the page, not of the person — see AdminScope.
        $middleware->alias([
            'v2.admin-scope' => \App\V2\Domains\Common\Middleware\MarkAdminScope::class,
        ]);

        // UI language for every web page and the v2 session API. Runs after
        // EncryptCookies (web group), so the cookie arrives decrypted.
        $middleware->web(append: \App\Http\Middleware\SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
