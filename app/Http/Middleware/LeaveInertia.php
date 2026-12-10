<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * For pages that aren't Inertia pages, such as the admin console. An Inertia
 * visit would show one in an error dialog, so tell the browser to load the
 * page in full instead.
 */
class LeaveInertia
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->inertia()) {
            return Inertia::location($request->fullUrl());
        }

        return $next($request);
    }
}
