<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

class UserDropdownMultiTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;
    protected $employeeCompany1;
    protected $employeeCompany2;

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
            ['name' => 'Company One User Isolation'],
            ['subdomain' => 'c1useriso', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two User Isolation'],
            ['subdomain' => 'c2useriso', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_useriso@fms.com'],
            [
                'name' => 'Admin C1 UserIso',
                'password' => bcrypt('password123'),
                'company_id' => $this->company1->id,
                'status' => 'Enable',
            ]
        );
        $this->user1->update(['company_id' => $this->company1->id, 'status' => 'Enable']);

        $this->user2 = User::firstOrCreate(
            ['email' => 'admin_c2_useriso@fms.com'],
            [
                'name' => 'Admin C2 UserIso',
                'password' => bcrypt('password123'),
                'company_id' => $this->company2->id,
                'status' => 'Enable',
            ]
        );
        $this->user2->update(['company_id' => $this->company2->id, 'status' => 'Enable']);

        $this->employeeCompany1 = User::firstOrCreate(
            ['email' => 'c1_staff_secret@fms.com'],
            [
                'name' => 'C1 Staff Employee',
                'password' => bcrypt('password123'),
                'company_id' => $this->company1->id,
                'status' => 'Enable',
            ]
        );
        $this->employeeCompany1->update(['company_id' => $this->company1->id, 'status' => 'Enable']);

        $this->employeeCompany2 = User::firstOrCreate(
            ['email' => 'c2_staff_confidential@fms.com'],
            [
                'name' => 'C2 Staff Confidential',
                'password' => bcrypt('password123'),
                'company_id' => $this->company2->id,
                'status' => 'Enable',
            ]
        );
        $this->employeeCompany2->update(['company_id' => $this->company2->id, 'status' => 'Enable']);
    }

    public function test_user_scope_for_current_tenant_isolates_users()
    {
        $this->actingAs($this->user1);
        $c1Users = User::forCurrentTenant()->pluck('id')->toArray();

        $this->assertContains($this->user1->id, $c1Users);
        $this->assertContains($this->employeeCompany1->id, $c1Users);
        $this->assertNotContains($this->user2->id, $c1Users);
        $this->assertNotContains($this->employeeCompany2->id, $c1Users);

        $this->actingAs($this->user2);
        $c2Users = User::forCurrentTenant()->pluck('id')->toArray();

        $this->assertContains($this->user2->id, $c2Users);
        $this->assertContains($this->employeeCompany2->id, $c2Users);
        $this->assertNotContains($this->user1->id, $c2Users);
        $this->assertNotContains($this->employeeCompany1->id, $c2Users);
    }

    public function test_trade_partner_create_view_users_are_scoped_to_current_company()
    {
        $res = $this->actingAs($this->user1)
            ->get(route('trade-partner.create'));

        $res->assertStatus(200);
        $viewUsers = $res->viewData('users');
        $userIds = $viewUsers->pluck('id')->toArray();

        $this->assertContains($this->user1->id, $userIds);
        $this->assertContains($this->employeeCompany1->id, $userIds);
        $this->assertNotContains($this->user2->id, $userIds);
        $this->assertNotContains($this->employeeCompany2->id, $userIds);
    }

    public function test_air_booking_view_users_are_scoped_to_current_company()
    {
        $res = $this->actingAs($this->user1)
            ->get(route('air-bookings.index'));

        $res->assertStatus(200);
        $viewUsers = $res->viewData('users');
        $userIds = $viewUsers->pluck('id')->toArray();

        $this->assertContains($this->user1->id, $userIds);
        $this->assertContains($this->employeeCompany1->id, $userIds);
        $this->assertNotContains($this->user2->id, $userIds);
        $this->assertNotContains($this->employeeCompany2->id, $userIds);
    }

    public function test_warehouse_automobile_view_users_are_scoped_to_current_company()
    {
        $res = $this->actingAs($this->user1)
            ->get(route('warehouse.automobile.index'));

        $res->assertStatus(200);
        $viewUsers = $res->viewData('users');
        $userIds = $viewUsers->pluck('id')->toArray();

        $this->assertContains($this->user1->id, $userIds);
        $this->assertContains($this->employeeCompany1->id, $userIds);
        $this->assertNotContains($this->user2->id, $userIds);
        $this->assertNotContains($this->employeeCompany2->id, $userIds);
    }

    public function test_user_log_report_view_users_are_scoped_to_current_company()
    {
        $res = $this->actingAs($this->user1)
            ->get(route('report.user-log'));

        $res->assertStatus(200);
        $viewUsers = $res->viewData('users');
        $userIds = $viewUsers->pluck('id')->toArray();

        $this->assertContains($this->user1->id, $userIds);
        $this->assertContains($this->employeeCompany1->id, $userIds);
        $this->assertNotContains($this->user2->id, $userIds);
        $this->assertNotContains($this->employeeCompany2->id, $userIds);
    }
}
