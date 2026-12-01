<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        foreach ($roles as $role) {
            if ($role === 'approver' && (bool) $request->user()->can_approve_leaves) {
                return $next($request);
            }
            if ($request->user()->hasRole($role)) {
                return $next($request);
            }
        }

        abort(403, 'Akses tidak diizinkan untuk peran ini.');
    }
}
