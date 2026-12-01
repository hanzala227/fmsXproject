<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckAccountStatus
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!auth()->check()) {
            return $next($request);
        }

        $user = auth()->user();

        // SuperAdmin bypasses all checks
        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        // Skip auth routes to prevent redirect loops
        if ($request->routeIs('login', 'logout', 'register', 'password.*', 'verification.*')) {
            return $next($request);
        }

        // Check user status
        if (!$user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Your account has been deactivated. Please contact your administrator.'], 403);
            }
            return redirect()->route('login')->withErrors([
                'email' => 'Your account has been deactivated. Please contact your administrator.',
            ]);
        }

        // Strict Multi-Tenant Enforcement: Non-superadmin users must be associated with a valid tenant company
        if (empty($user->company_id)) {
            abort(403, 'Your account is not associated with any company.');
        }

        // Check company status
        if ($user->company && $user->company->status !== 'active') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Your company account has been deactivated. Please contact the system administrator.'], 403);
            }
            return redirect()->route('login')->withErrors([
                'email' => 'Your company account has been deactivated. Please contact the system administrator.',
            ]);
        }

        return $next($request);
    }
}
