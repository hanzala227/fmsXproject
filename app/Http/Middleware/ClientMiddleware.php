<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClientMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check() && strcasecmp(auth()->user()->role ?? '', 'client') === 0) {
            return $next($request);
        }
        
        abort(403, 'Unauthorized access.');
    }
}

