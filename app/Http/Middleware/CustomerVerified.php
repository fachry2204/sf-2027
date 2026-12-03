<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;

class CustomerVerified
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Verified customers pass through.
        if (Gate::check('customer.verified')) {
            return $next($request);
        }

        // API/SPA clients must not follow an HTML redirect — tell them plainly.
        if ($request->expectsJson()) {
            abort(403, 'Your account needs to be verified before you can access this.');
        }

        // Browser navigation: send the user to something they can see.
        if (Gate::check('customer')) {
            return redirect()->route('pending');
        }
        if (Gate::check('admin')) {
            return redirect()->route('admin.home');
        }

        Auth::logout();
        return redirect()->route('login');
    }
}
