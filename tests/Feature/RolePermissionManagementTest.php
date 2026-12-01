<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Company;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RolePermissionManagementTest extends TestCase
{
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX2.0',
            ]);
            \Illuminate\Support\Facades\DB::purge('sqlite');
            \Illuminate\Support\Facades\DB::purge('mysql');
            \Illuminate\Support\Facades\DB::reconnect('mysql');
        }

        $this->adminUser = User::where('role', 'Admin')->first()
            ?? User::first()
            ?? User::factory()->create(['role' => 'Admin', 'company_id' => 1]);
    }

    public function test_tenant_admin_can_view_roles_list()
    {
        $response = $this->actingAs($this->adminUser)->get(route('settings.roles.index'));
        $response->assertOk();
        $response->assertSee('Roles & Access Control', false);
        $response->assertSee('Company Roles', false);
        $response->assertSee('Operation', false);
    }

    public function test_tenant_admin_can_view_permissions_matrix()
    {
        $response = $this->actingAs($this->adminUser)->get(route('settings.roles.matrix'));
        $response->assertOk();
        $response->assertSee('Role Permission Assignment Matrix', false);
        $response->assertSee('Save Changes', false);
    }

    public function test_tenant_admin_can_update_role_permission_matrix()
    {
        $opRole = Role::firstOrCreate(['name' => 'Operation', 'guard_name' => 'web']);
        $perm = Permission::first() ?? Permission::create(['name' => 'Module: Ocean Import', 'module_name' => 'Ocean Import', 'guard_name' => 'web']);

        $response = $this->actingAs($this->adminUser)->post(route('settings.roles.matrix.update'), [
            'matrix' => [
                $opRole->id => [
                    $perm->id => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('settings.roles.matrix'));
        $response->assertSessionHas('success');
        $this->assertTrue($opRole->fresh()->hasPermissionTo($perm->name));
    }

    public function test_sidebar_and_navbar_render_roles_and_support_links()
    {
        $response = $this->actingAs($this->adminUser)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Roles & Permissions', false);
        $response->assertSee('Permission Matrix', false);
        $response->assertSee('Support Center', false);
    }
}
