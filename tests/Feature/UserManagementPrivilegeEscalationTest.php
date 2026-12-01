<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class UserManagementPrivilegeEscalationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $adminCompany1;
    protected $superAdmin;
    protected $employeeCompany1;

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
            ['name' => 'Company One Priv Esc Test'],
            ['subdomain' => 'c1privesc', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Priv Esc Test'],
            ['subdomain' => 'c2privesc', 'status' => 'active']
        );

        $this->adminCompany1 = User::firstOrCreate(
            ['email' => 'admin_c1_privesc@fms.com'],
            [
                'name' => 'Admin C1 PrivEsc',
                'first_name' => 'Admin',
                'last_name' => 'C1',
                'password' => Hash::make('c1password'),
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

        $this->superAdmin = User::firstOrCreate(
            ['email' => 'superadmin_privesc@fms.com'],
            [
                'name' => 'Global SuperAdmin PrivEsc',
                'first_name' => 'Global',
                'last_name' => 'SuperAdmin',
                'password' => Hash::make('superadmin_pass'),
                'company_id' => null,
                'role' => 'SuperAdmin',
                'status' => 'Enable',
            ]
        );
        $this->superAdmin->update([
            'company_id' => null,
            'role' => 'SuperAdmin',
            'status' => 'Enable',
        ]);

        $this->employeeCompany1 = User::firstOrCreate(
            ['email' => 'employee_c1_privesc@fms.com'],
            [
                'name' => 'Employee C1 PrivEsc',
                'first_name' => 'Employee',
                'last_name' => 'C1',
                'password' => Hash::make('emp_pass'),
                'company_id' => $this->company1->id,
                'role' => 'Operation',
                'status' => 'Enable',
            ]
        );
        $this->employeeCompany1->update([
            'company_id' => $this->company1->id,
            'role' => 'Operation',
            'status' => 'Enable',
        ]);
    }

    /**
     * MT-11: Tenant company admin cannot create a user with role SuperAdmin.
     */
    public function test_tenant_admin_cannot_create_user_with_superadmin_role(): void
    {
        $uniqueEmail = 'escalated_' . uniqid() . '@fms.com';
        $payload = [
            'first_name' => 'Hacker',
            'last_name' => 'Escalate',
            'email' => $uniqueEmail,
            'role' => 'SuperAdmin',
            'status' => 'Enable',
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson('/api/users', $payload);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
        $this->assertDatabaseMissing('users', [
            'email' => $uniqueEmail,
        ]);
    }

    /**
     * MT-11: Tenant admin CAN create regular operational/admin users for their company.
     */
    public function test_tenant_admin_can_create_normal_user_for_their_company(): void
    {
        $uniqueEmail = 'legit_user_' . uniqid() . '@fms.com';
        $payload = [
            'first_name' => 'Valid',
            'last_name' => 'Operator',
            'email' => $uniqueEmail,
            'role' => 'Operation',
            'status' => 'Enable',
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson('/api/users', $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $createdUser = User::where('email', $uniqueEmail)->first();
        $this->assertNotNull($createdUser);
        $this->assertEquals($this->company1->id, $createdUser->company_id);
        $this->assertEquals('Operation', $createdUser->role);
    }

    /**
     * MT-11: Tenant admin cannot elevate existing user to SuperAdmin via update.
     */
    public function test_tenant_admin_cannot_update_existing_user_to_superadmin(): void
    {
        $payload = [
            'first_name' => $this->employeeCompany1->first_name,
            'last_name' => $this->employeeCompany1->last_name,
            'email' => $this->employeeCompany1->email,
            'role' => 'SuperAdmin',
        ];

        $response = $this->actingAs($this->adminCompany1)->putJson('/api/users/' . $this->employeeCompany1->id, $payload);

        $response->assertStatus(422);
        $this->employeeCompany1->refresh();
        $this->assertEquals('Operation', $this->employeeCompany1->role);
    }

    /**
     * MT-11: Tenant admin cannot modify a SuperAdmin account.
     */
    public function test_tenant_admin_cannot_modify_superadmin_account(): void
    {
        $payload = [
            'first_name' => 'Modified',
            'last_name' => 'SuperAdmin',
            'email' => $this->superAdmin->email,
            'role' => 'Admin',
        ];

        $response = $this->actingAs($this->adminCompany1)->putJson('/api/users/' . $this->superAdmin->id, $payload);

        $response->assertStatus(403);
    }

    /**
     * MT-11: Tenant admin cannot delete a SuperAdmin account.
     */
    public function test_tenant_admin_cannot_delete_superadmin_account(): void
    {
        $response = $this->actingAs($this->adminCompany1)->deleteJson('/api/users/' . $this->superAdmin->id);

        $response->assertStatus(403);
        $this->assertDatabaseHas('users', ['id' => $this->superAdmin->id]);
    }

    /**
     * MT-11: Tenant admin cannot reset password for a SuperAdmin account.
     */
    public function test_tenant_admin_cannot_reset_superadmin_password(): void
    {
        $response = $this->actingAs($this->adminCompany1)->postJson('/api/users/' . $this->superAdmin->id . '/reset-password', [
            'new_password' => 'HackedPassword123!',
            'new_password_confirmation' => 'HackedPassword123!',
        ]);

        $response->assertStatus(403);
    }

    /**
     * MT-11: Tenant admin cannot update module access for a SuperAdmin account.
     */
    public function test_tenant_admin_cannot_update_module_access_for_superadmin(): void
    {
        $response = $this->actingAs($this->adminCompany1)->postJson('/api/users/' . $this->superAdmin->id . '/module-access', [
            'modules' => ['ocean-import'],
        ]);

        $response->assertStatus(403);
    }

    /**
     * MT-11: Bulk save rejects role escalation to SuperAdmin.
     */
    public function test_tenant_admin_cannot_escalate_role_via_bulk_save(): void
    {
        $payload = [
            'users' => [
                [
                    'id' => $this->employeeCompany1->id,
                    'first_name' => $this->employeeCompany1->first_name,
                    'last_name' => $this->employeeCompany1->last_name,
                    'email' => $this->employeeCompany1->email,
                    'role' => 'SuperAdmin',
                ],
            ],
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson('/api/users/bulk-save', $payload);

        $response->assertStatus(422);
        $this->employeeCompany1->refresh();
        $this->assertEquals('Operation', $this->employeeCompany1->role);
    }

    /**
     * MT-11: Global SuperAdmin can manage users without escalation restrictions.
     */
    public function test_superadmin_can_manage_users_without_restriction(): void
    {
        $superEmail = 'new_super_' . uniqid() . '@fms.com';
        $payload = [
            'first_name' => 'Co',
            'last_name' => 'SuperAdmin',
            'email' => $superEmail,
            'role' => 'SuperAdmin',
            'status' => 'Enable',
        ];

        $response = $this->actingAs($this->superAdmin)->postJson('/api/users', $payload);

        $response->assertStatus(200);
        $newUser = User::where('email', $superEmail)->first();
        $this->assertNotNull($newUser);
        $this->assertEquals('SuperAdmin', $newUser->role);
    }
}
