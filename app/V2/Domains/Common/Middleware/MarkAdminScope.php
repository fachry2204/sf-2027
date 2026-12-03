<?php

namespace App\V2\Domains\Common\Middleware;

use App\V2\Domains\Common\Services\AdminScope;
use Closure;
use Illuminate\Http\Request;

/**
 * Marks the request as served by the admin surface.
 *
 * Applied to the v2/admin route groups and nowhere else. Without it every
 * admin-only behaviour would key on the caller's permissions alone, which hands
 * the admin view to a staff member browsing their own customer pages.
 *
 * This does NOT grant anything: the can: middleware on each route still decides
 * who may be there. It only says which surface the request arrived through.
 */
class MarkAdminScope
{
    public function __construct(private readonly AdminScope $scope)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $this->scope->enable();

        return $next($request);
    }
}
