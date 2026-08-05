<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-name based authorization. A route named "ledgers.manage" requires the permission
 * (gate ability) "ledgers.manage". Routes whose name has no matching permission are left
 * open to any authenticated user (e.g. the dashboard), so only feature routes are gated.
 * The authoritative check still happens inside each component's authorizePage() call.
 */
class Acl
{
    public function handle(Request $request, Closure $next): Response
    {
        $ability = Route::currentRouteName();

        if ($ability && Gate::has($ability) && Gate::denies($ability)) {
            abort(403, "You do not have permission to access: {$ability}");
        }

        return $next($request);
    }
}
