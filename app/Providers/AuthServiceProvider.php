<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use App\Models\User;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot()
    {
        // Define a gate for admin dashboard access
        Gate::define('admin-dashboard', function (User $user) {
            return $user->isSuperAdmin();
        });
    }
}