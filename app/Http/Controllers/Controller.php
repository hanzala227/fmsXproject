<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Resolve the active tenant company_id securely.
     * Enforces fail-closed: aborts 403 if unauthenticated or tenant user lacks company_id.
     */
    protected function getCompanyId(bool $required = true): ?int
    {
        $user = auth()->user();

        if ($user && $user->isSuperAdmin()) {
            $cid = (int) (request('tenant_id') ?: (request('company_id') ?: session('active_tenant_id', 0)));
            if ($cid > 0) {
                return $cid;
            }
            if ($required) {
                $first = \App\Models\Company::first();
                return $first ? (int) $first->id : 1;
            }
            return null;
        }

        if (!$user || empty($user->company_id)) {
            if ($required) {
                abort(403, 'Unauthorized access: tenant company required.');
            }
            return null;
        }

        return (int) $user->company_id;
    }

    /**
     * Scope a query to the current tenant fail-closed.
     * If company_id is provided or resolved, filters by where($column, $cid).
     * If user is not superadmin and has no company_id, enforces fail-closed `whereRaw('1 = 0')`.
     */
    protected function scopeTenant($query, ?int $companyId = null, string $column = 'company_id')
    {
        $cid = $companyId ?: $this->getCompanyId(false);
        if ($cid) {
            return $query->where($column, $cid);
        }
        if (auth()->user()?->isSuperAdmin()) {
            return $query;
        }
        return $query->whereRaw('1 = 0');
    }
}
