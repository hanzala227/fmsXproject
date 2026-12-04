<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!auth()->check() || !auth()->user()->isInternalStaff()) {
            abort(403, 'Unauthorized. Internal portal access required.');
        }

        return $next($request);
    }
}
