<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'super-admin' => \App\Http\Middleware\SuperAdmin::class,
            'super-admin.perm' => \App\Http\Middleware\SuperAdminPermission::class,
            'check-status' => \App\Http\Middleware\CheckAccountStatus::class,
            'module-access' => \App\Http\Middleware\CheckModuleAccess::class,
            'customer-access' => \App\Http\Middleware\CheckCustomerAccess::class,
            'client' => \App\Http\Middleware\ClientMiddleware::class,
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            
        ]);
        $middleware->appendToGroup('web', \App\Http\Middleware\CheckAccountStatus::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\CheckModuleAccess::class);
        $middleware->validateCsrfTokens(except: [
            'paddle/*',
            'api/*',
            'webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                if (
                    $e instanceof \Illuminate\Validation\ValidationException ||
                    $e instanceof \Illuminate\Auth\AuthenticationException ||
                    $e instanceof \Illuminate\Auth\Access\AuthorizationException ||
                    $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                ) {
                    return null;
                }

                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage() ?: 'Unauthorized or resource not found.',
                    ], $e->getStatusCode());
                }

                $safeMsg = \App\Services\SafeError::message($e, 'An unexpected server error occurred. Please try again.');
                return response()->json([
                    'success' => false,
                    'message' => $safeMsg,
                ], 500);
            }
        });
    })->create();
