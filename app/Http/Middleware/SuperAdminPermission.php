<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SuperAdminPermission
{
    /**
     * Allow SuperAdmin unconditionally; require Spatie permission for other internal staff (Developer/Support).
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = auth()->user();

        if (!$user || !$user->isInternalStaff()) {
            abort(403, 'Unauthorized.');
        }

        if ($user->isSuperAdmin() || $user->can($permission)) {
            return $next($request);
        }

        abort(403, 'You do not have permission to access this module.');
    }
}
