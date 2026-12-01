<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    /**
     * Apply the tenant scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model)
    {
        static $resolving = false;
        if ($resolving) {
            return;
        }

        $resolving = true;
        try {
            if (auth()->check()) {
                $user = auth()->user();

                // 1. SuperAdmin: Full platform visibility across all companies
                if ($user && $user->isSuperAdmin()) {
                    $tenantFilter = request('tenant_id') ?: (request('company_id') ?: session('active_tenant_id'));
                    if ($tenantFilter) {
                        $builder->where($model->getTable() . '.company_id', (int) $tenantFilter);
                    }
                    return;
                }

                // 2. Normal Tenant Staff / Operator / Admin: Strict tenant isolation
                if ($user && $user->company_id) {
                    $builder->where($model->getTable() . '.company_id', (int) $user->company_id);
                    return;
                }

                // 2B. Logged in non-superadmin user with NULL company_id must FAIL CLOSED
                $builder->whereRaw('1 = 0');
                return;
            }

            // 3. Unauthenticated context:
            // When running in CLI/console (migrations, seeders, console commands), do not block
            if (!app()->runningInConsole()) {
                // Defense-in-depth: Unauthenticated web/api requests must never leak multi-tenant records
                $builder->whereRaw('1 = 0');
            }
        } finally {
            $resolving = false;
        }
    }
}
