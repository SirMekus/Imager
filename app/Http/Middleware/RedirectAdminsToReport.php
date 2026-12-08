<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admins only use the reporting page: the user-facing app (generating,
 * history, credits) sends them there instead.
 */
class RedirectAdminsToReport
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isAdmin()) {
            abort_if($request->expectsJson(), Response::HTTP_FORBIDDEN);

            return to_route('admin.report');
        }

        return $next($request);
    }
}
