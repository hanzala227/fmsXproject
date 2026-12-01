<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class RolePermissionMultiTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $adminCompany1;
    protected $adminCompany2;
    protected $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX2.0',
            ]);
            DB::purge('sqlite');
            DB::purge('mysql');
            DB::reconnect('mysql');
        }

        $this->company1 = Company::firstOrCreate(
            ['name' => 'Company One Role Test'],
            ['subdomain' => 'c1roles', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Role Test'],
            ['subdomain' => 'c2roles', 'status' => 'active']
        );

        $this->adminCompany1 = User::firstOrCreate(
            ['email' => 'admin_c1_roles@fms.com'],
            [
                'name' => 'Admin C1 Roles',
                'password' => Hash::make('c1pass'),
                'company_id' => $this->company1->id,
                'role' => 'Admin',
                'status' => 'Enable',
            ]
        );
        $this->adminCompany1->update([
            'company_id' => $this->company1->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $this->adminCompany2 = User::firstOrCreate(
            ['email' => 'admin_c2_roles@fms.com'],
            [
                'name' => 'Admin C2 Roles',
                'password' => Hash::make('c2pass'),
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
            ]
        );
        $this->adminCompany2->update([
            'company_id' => $this->company2->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $this->superAdmin = User::firstOrCreate(
            ['email' => 'superadmin_roles@fms.com'],
            [
                'name' => 'SuperAdmin Roles',
                'password' => Hash::make('superpass'),
                'company_id' => null,
                'role' => 'SuperAdmin',
                'status' => 'Enable',
            ]
        );
    }

    /**
     * MT-12: Each company has isolated roles scoped by company_id.
     */
    public function test_tenant_roles_are_scoped_to_company(): void
    {
        $role1 = Role::firstOrCreate([
            'name' => 'Test Operator C1',
            'guard_name' => 'web',
            'company_id' => $this->company1->id,
        ]);

        $role2 = Role::firstOrCreate([
            'name' => 'Test Operator C2',
            'guard_name' => 'web',
            'company_id' => $this->company2->id,
        ]);

        $this->assertEquals($this->company1->id, $role1->company_id);
        $this->assertEquals($this->company2->id, $role2->company_id);

        // Company 1 list does not include Company 2 roles
        $response1 = $this->actingAs($this->adminCompany1)->get(route('settings.roles.index'));
        $response1->assertOk();
        $response1->assertSee('Test Operator C1', false);
        $response1->assertDontSee('Test Operator C2', false);

        // Company 2 list does not include Company 1 roles
        $response2 = $this->actingAs($this->adminCompany2)->get(route('settings.roles.index'));
        $response2->assertOk();
        $response2->assertSee('Test Operator C2', false);
        $response2->assertDontSee('Test Operator C1', false);
    }

    /**
     * MT-12: Company 1 updating role matrix never contaminates Company 2's role permissions.
     */
    public function test_company1_updating_permissions_does_not_affect_company2(): void
    {
        $perm = Permission::first() ?? Permission::create([
            'name' => 'Module: Ocean Import',
            'module_name' => 'Ocean Import',
            'guard_name' => 'web',
        ]);

        // Ensure both companies have an 'Operation' role
        $roleC1 = Role::firstOrCreate([
            'name' => 'Operation',
            'guard_name' => 'web',
            'company_id' => $this->company1->id,
        ]);

        $roleC2 = Role::firstOrCreate([
            'name' => 'Operation',
            'guard_name' => 'web',
            'company_id' => $this->company2->id,
        ]);

        // Start with roleC2 having the permission
        $roleC2->syncPermissions([$perm]);
        $this->assertTrue($roleC2->fresh()->hasPermissionTo($perm->name));

        // Start with roleC1 having NO permissions
        $roleC1->syncPermissions([]);
        $this->assertFalse($roleC1->fresh()->hasPermissionTo($perm->name));

        // Company 1 posts matrix updating ONLY their own role
        $response = $this->actingAs($this->adminCompany1)->post(route('settings.roles.matrix.update'), [
            'matrix' => [
                $roleC1->id => [
                    $perm->id => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('settings.roles.matrix'));

        // Company 1's role now has the permission
        $this->assertTrue($roleC1->fresh()->hasPermissionTo($perm->name));

        // Company 2's role is STILL completely intact with its own permission state
        $this->assertTrue($roleC2->fresh()->hasPermissionTo($perm->name));

        // Now Company 1 strips the permission from their role
        $responseStrip = $this->actingAs($this->adminCompany1)->post(route('settings.roles.matrix.update'), [
            'matrix' => [
                $roleC1->id => [],
            ],
        ]);

        $responseStrip->assertRedirect(route('settings.roles.matrix'));

        // Company 1's role no longer has permission
        $this->assertFalse($roleC1->fresh()->hasPermissionTo($perm->name));

        // CRITICAL CHECK: Company 2's role was NEVER contaminated and still has the permission!
        $this->assertTrue($roleC2->fresh()->hasPermissionTo($perm->name));
    }

    /**
     * MT-12: Company 1 cannot tamper with Company 2's roles via IDOR payload in matrix update.
     */
    public function test_company1_cannot_tamper_with_company2_roles_in_matrix(): void
    {
        $perm = Permission::first() ?? Permission::create([
            'name' => 'Module: Ocean Import',
            'module_name' => 'Ocean Import',
            'guard_name' => 'web',
        ]);

        $roleC2 = Role::firstOrCreate([
            'name' => 'Custom C2 Operator',
            'guard_name' => 'web',
            'company_id' => $this->company2->id,
        ]);
        $roleC2->syncPermissions([$perm]);

        // Company 1 admin attempts IDOR attack passing Company 2's role ID with empty permissions
        $response = $this->actingAs($this->adminCompany1)->post(route('settings.roles.matrix.update'), [
            'matrix' => [
                $roleC2->id => [],
            ],
        ]);

        $response->assertRedirect(route('settings.roles.matrix'));

        // Company 2's role permissions were NOT touched
        $this->assertTrue($roleC2->fresh()->hasPermissionTo($perm->name));
    }
}
