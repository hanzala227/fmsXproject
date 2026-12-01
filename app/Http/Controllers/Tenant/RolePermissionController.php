<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\SuperAdminAuditLog;
use App\Models\User;

class RolePermissionController extends Controller
{
    /**
     * Display tenant-scoped roles list for Company Admins.
     */
    public function index(Request $request)
    {
        $currentUser = auth()->user();
        $isSuper = $currentUser?->isSuperAdmin() ?? false;

        $this->ensureCompanyRolesExist($currentUser);

        $query = Role::withCount('permissions');

        if (!$isSuper) {
            // Strictly scope to current tenant company
            $query->where('company_id', $currentUser->company_id)
                  ->where('name', '!=', 'SuperAdmin');
        } else {
            if ($request->filled('company_id')) {
                $query->where('company_id', $request->company_id);
            } else {
                $query->whereNull('company_id');
            }
        }

        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        $roles = $query->orderBy('id', 'asc')->paginate(15)->withQueryString();

        // Scope user counts to tenant company if not super admin
        foreach ($roles as $role) {
            if ($isSuper) {
                $role->company_users_count = $role->users()->count();
            } else {
                $role->company_users_count = $role->users()
                    ->where('company_id', $currentUser->company_id)
                    ->count();
            }
        }

        return view('settings.roles.index', compact('roles', 'isSuper'));
    }

    /**
     * Display role permission assignment matrix for Company Admins.
     */
    public function matrix()
    {
        $currentUser = auth()->user();
        $isSuper = $currentUser?->isSuperAdmin() ?? false;

        $this->ensureCompanyRolesExist($currentUser);

        $roleQuery = Role::with('permissions')->orderBy('id', 'asc');
        if (!$isSuper) {
            $roleQuery->where('company_id', $currentUser->company_id)
                      ->where('name', '!=', 'SuperAdmin');
        } else {
            if (request()->filled('company_id')) {
                $roleQuery->where('company_id', request('company_id'));
            } else {
                $roleQuery->whereNull('company_id');
            }
        }
        $roles = $roleQuery->get();

        $permissions = Permission::orderBy('module_name')->orderBy('name')->get();

        $permissionsGrouped = $permissions->groupBy(function ($perm) {
            if (!empty($perm->module_name)) {
                return $perm->module_name;
            }
            $parts = explode('.', $perm->name);
            return count($parts) > 1 ? ucfirst($parts[0]) : 'General';
        });

        $rolePermMap = [];
        foreach ($roles as $role) {
            $rolePermMap[$role->id] = $role->permissions->pluck('id')->flip()->toArray();
        }

        return view('settings.roles.matrix', compact('roles', 'permissions', 'permissionsGrouped', 'rolePermMap', 'isSuper'));
    }

    /**
     * Update permissions matrix.
     */
    public function updateMatrix(Request $request)
    {
        $currentUser = auth()->user();
        $isSuper = $currentUser?->isSuperAdmin() ?? false;

        $this->ensureCompanyRolesExist($currentUser);

        $matrix = $request->input('matrix', []);
        $allPermissions = Permission::all()->keyBy('id');

        $roleQuery = Role::query();
        if (!$isSuper) {
            // STRICT TENANT ISOLATION: A tenant admin can ONLY update roles belonging to their own company!
            $roleQuery->where('company_id', $currentUser->company_id)
                      ->where('name', '!=', 'SuperAdmin');
        } else {
            if ($request->filled('company_id')) {
                $roleQuery->where('company_id', $request->company_id);
            } else {
                $roleQuery->whereNull('company_id');
            }
        }
        $targetRoles = $roleQuery->get();

        foreach ($targetRoles as $role) {
            // Guard against modifying SuperAdmin permissions by tenant admin
            if (strcasecmp($role->name, 'SuperAdmin') === 0 && !$isSuper) {
                continue;
            }

            $selectedPermIds = array_keys($matrix[$role->id] ?? []);
            $permsToSync = $allPermissions->whereIn('id', $selectedPermIds);
            $role->syncPermissions($permsToSync);
        }

        if (class_exists(SuperAdminAuditLog::class)) {
            SuperAdminAuditLog::log('updated_role_matrix', 'role_permission_matrix', null, [
                'updated_by' => $currentUser->id,
                'company_id' => $currentUser->company_id,
            ]);
        }

        return redirect()->route('settings.roles.matrix')->with('success', 'Role permission matrix updated successfully.');
    }

    /**
     * Ensure the tenant company has cloned working roles from baseline templates.
     */
    protected function ensureCompanyRolesExist(?User $currentUser): void
    {
        if (!$currentUser || $currentUser->isSuperAdmin() || !$currentUser->company_id) {
            return;
        }

        $companyId = $currentUser->company_id;
        $exists = Role::where('company_id', $companyId)->exists();
        if (!$exists) {
            // Seed company-specific roles from default templates or company 1 baseline
            $defaultRoles = Role::where(function ($q) {
                    $q->whereNull('company_id')->orWhere('company_id', 1);
                })
                ->where('name', '!=', 'SuperAdmin')
                ->with('permissions')
                ->get()
                ->unique('name');

            foreach ($defaultRoles as $defRole) {
                $role = Role::create([
                    'name' => $defRole->name,
                    'guard_name' => $defRole->guard_name ?: 'web',
                    'company_id' => $companyId,
                ]);
                if ($defRole->permissions->isNotEmpty()) {
                    $role->syncPermissions($defRole->permissions);
                }
            }
        }
    }
}
