<?php

namespace App\Http\Middleware;

use App\Models\User\User;
use Closure;
use Illuminate\Http\Request;

/** Staff may not change an account that holds a permission they do not have themselves. */
class EnsureNotOutranked
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        $id = $request->route('id') ?? $request->input('userid');

        if (! $request->isMethodSafe() && $id && ! $actor->can('manage-roles') && ($target = User::find($id))) {
            $held = fn (User $u) => $u->roles()->with('permissions')->get()->flatMap->permissions->pluck('slug');

            abort_if($held($target)->diff($held($actor))->isNotEmpty(), 403, __('This account has more access than yours.'));
        }

        return $next($request);
    }
}
