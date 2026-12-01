<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\TradePartner;
use App\Models\Country;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class TradePartnerPortalAccountTakeoverTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $adminCompany1;
    protected $adminCompany2;
    protected $superAdmin;
    protected $country;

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
            ['name' => 'Company One ATO Test'],
            ['subdomain' => 'c1ato', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two ATO Test'],
            ['subdomain' => 'c2ato', 'status' => 'active']
        );

        $this->adminCompany1 = User::firstOrCreate(
            ['email' => 'admin_c1_ato@fms.com'],
            [
                'name' => 'Admin C1 ATO',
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

        $this->adminCompany2 = User::firstOrCreate(
            ['email' => 'admin_c2_ato@fms.com'],
            [
                'name' => 'Admin C2 ATO Target',
                'password' => Hash::make('c2_secure_pass'),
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
            ['email' => 'superadmin_ato@fms.com'],
            [
                'name' => 'Global SuperAdmin Target',
                'password' => Hash::make('super_secure_pass'),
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

        $this->country = Country::where('code', 'USA')->orWhere('name', 'United States')->first() ?: Country::first();
    }

    public function test_cannot_take_over_another_tenant_user_via_portal_creation()
    {
        $oldPasswordHash = $this->adminCompany2->password;

        // Operator in Company 1 tries to create partner with Company 2's admin email
        $res = $this->actingAs($this->adminCompany1)
            ->postJson(route('trade-partner.store'), [
                'type' => 'CS',
                'name' => 'Hostile Partner ATO',
                'print_name' => 'Hostile Partner Print',
                'country_id' => $this->country->id,
                'portal_email' => $this->adminCompany2->email,
                'portal_password' => 'newhackedpass123',
            ]);

        $res->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertStringContainsString('already registered to another organization', json_encode($res->json()));

        // Verify Company 2 admin is completely untampered
        $this->adminCompany2->refresh();
        $this->assertEquals($this->company2->id, $this->adminCompany2->company_id);
        $this->assertEquals('Admin', $this->adminCompany2->role);
        $this->assertEquals($oldPasswordHash, $this->adminCompany2->password);
    }

    public function test_cannot_take_over_or_downgrade_superadmin_via_portal_access()
    {
        $oldPasswordHash = $this->superAdmin->password;

        $partner = TradePartner::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'name' => 'Partner for SuperAdmin Test ' . uniqid(),
            'code' => 'SA-' . uniqid(),
            'type' => 'CLIENT',
        ]);

        // Attempt via grantAccess API
        $res = $this->actingAs($this->adminCompany1)
            ->postJson(route('trade-partner.grant-access', $partner->id), [
                'email' => $this->superAdmin->email,
                'password' => 'takeover123',
            ]);

        $res->assertStatus(422)
            ->assertJson(['success' => false]);

        // Verify SuperAdmin is intact
        $this->superAdmin->refresh();
        $this->assertNull($this->superAdmin->company_id);
        $this->assertEquals('SuperAdmin', $this->superAdmin->role);
        $this->assertEquals($oldPasswordHash, $this->superAdmin->password);
    }

    public function test_legitimate_portal_user_can_be_created_and_updated_for_client()
    {
        $partner = TradePartner::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'name' => 'Legit Partner ' . uniqid(),
            'code' => 'LEGIT-' . uniqid(),
            'type' => 'CLIENT',
        ]);

        $freshClientEmail = 'client_legit_' . uniqid() . '@example.com';

        $res = $this->actingAs($this->adminCompany1)
            ->postJson(route('trade-partner.grant-access', $partner->id), [
                'email' => $freshClientEmail,
                'password' => 'clientSecret123',
            ]);

        $res->assertStatus(200)
            ->assertJson(['success' => true]);

        $user = User::where('email', $freshClientEmail)->first();
        $this->assertNotNull($user);
        $this->assertEquals('client', $user->role);
        $this->assertEquals($this->company1->id, $user->company_id);
        $this->assertEquals($partner->id, $user->trade_partner_id);
        $this->assertTrue(Hash::check('clientSecret123', $user->password));

        // Update password for same client in same company succeeds
        $resUpdate = $this->actingAs($this->adminCompany1)
            ->postJson(route('trade-partner.grant-access', $partner->id), [
                'email' => $freshClientEmail,
                'password' => 'newPassword456',
            ]);

        $resUpdate->assertStatus(200);
        $user->refresh();
        $this->assertTrue(Hash::check('newPassword456', $user->password));
    }

    public function test_admin_cannot_accidentally_downgrade_own_account_when_creating_or_updating_partner()
    {
        $oldRole = $this->adminCompany1->role;
        $oldPass = $this->adminCompany1->password;

        // Admin submits form with their own email in portal_email
        $res = $this->actingAs($this->adminCompany1)
            ->post(route('trade-partner.store'), [
                'type' => 'CS',
                'name' => 'Self Downgrade Partner Test ' . uniqid(),
                'print_name' => 'Self Downgrade Print Name',
                'code' => 'SD-' . uniqid(),
                'country_id' => $this->country->id,
                'portal_email' => $this->adminCompany1->email,
                'portal_password' => 'newPassword123',
            ]);

        $res->assertSessionHasErrors('portal_email');

        $this->adminCompany1->refresh();
        $this->assertEquals($oldRole, $this->adminCompany1->role);
        $this->assertEquals($oldPass, $this->adminCompany1->password);
    }

    public function test_internal_staff_with_any_role_cannot_be_downgraded_to_client()
    {
        // User with 'Operation' role (not Operator)
        $staffUser = User::firstOrCreate(
            ['email' => 'operation_staff_' . uniqid() . '@fms.com'],
            [
                'name' => 'Operation Staff Member',
                'password' => Hash::make('staffPass123'),
                'company_id' => $this->company1->id,
                'role' => 'Operation',
                'status' => 'Enable',
            ]
        );

        $partner = TradePartner::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'name' => 'Staff Downgrade Partner Test ' . uniqid(),
            'print_name' => 'Staff Downgrade Partner Print',
            'code' => 'STF-' . uniqid(),
            'type' => 'CLIENT',
        ]);

        $res = $this->actingAs($this->adminCompany1)
            ->put(route('trade-partner.update', $partner->id), [
                'type' => 'CS',
                'name' => $partner->name,
                'print_name' => $partner->print_name,
                'country_id' => $this->country->id,
                'portal_email' => $staffUser->email,
                'portal_password' => 'shouldNotWorkPass',
            ]);

        $res->assertSessionHasErrors('portal_email');

        $staffUser->refresh();
        $this->assertEquals('Operation', $staffUser->role);
        $this->assertTrue(Hash::check('staffPass123', $staffUser->password));
    }
}
