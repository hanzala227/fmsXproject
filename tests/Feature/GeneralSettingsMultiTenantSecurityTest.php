<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class GeneralSettingsMultiTenantSecurityTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $adminCompany1;
    protected $adminCompany2;
    protected $operatorCompany1;
    protected $unlinkedUser;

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
            ['subdomain' => 'c1genset'],
            [
                'name' => 'Company One General Settings Test',
                'status' => 'active',
                'timezone' => 'America/New_York',
                'email' => 'c1@genset.com',
                'phone' => '+1 555 111 1111',
            ]
        );
        $this->company1->update([
            'name' => 'Company One General Settings Test',
            'timezone' => 'America/New_York',
            'email' => 'c1@genset.com',
            'phone' => '+1 555 111 1111',
        ]);

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'c2genset'],
            [
                'name' => 'Company Two General Settings Test',
                'status' => 'active',
                'timezone' => 'Asia/Dubai',
                'email' => 'c2@genset.com',
                'phone' => '+971 4 222 2222',
            ]
        );
        $this->company2->update([
            'name' => 'Company Two General Settings Test',
            'timezone' => 'Asia/Dubai',
            'email' => 'c2@genset.com',
            'phone' => '+971 4 222 2222',
        ]);

        $this->adminCompany1 = User::firstOrCreate(
            ['email' => 'admin_c1_genset@fms.com'],
            [
                'name' => 'Admin C1 GenSet',
                'password' => Hash::make('password123'),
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
            ['email' => 'admin_c2_genset@fms.com'],
            [
                'name' => 'Admin C2 GenSet',
                'password' => Hash::make('password123'),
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

        $this->operatorCompany1 = User::firstOrCreate(
            ['email' => 'operator_c1_genset@fms.com'],
            [
                'name' => 'Operator C1 GenSet',
                'password' => Hash::make('password123'),
                'company_id' => $this->company1->id,
                'role' => 'Operation',
                'status' => 'Enable',
            ]
        );
        $this->operatorCompany1->update([
            'company_id' => $this->company1->id,
            'role' => 'Operation',
            'status' => 'Enable',
        ]);

        $this->unlinkedUser = User::firstOrCreate(
            ['email' => 'unlinked_user_genset@fms.com'],
            [
                'name' => 'Unlinked User GenSet',
                'password' => Hash::make('password123'),
                'company_id' => null,
                'role' => 'user',
                'status' => 'Enable',
            ]
        );
        $this->unlinkedUser->update([
            'company_id' => null,
            'role' => 'user',
            'status' => 'Enable',
        ]);
    }

    /**
     * MT-13: Non-admin users cannot access general settings.
     */
    public function test_non_admin_cannot_access_general_settings(): void
    {
        $response = $this->actingAs($this->operatorCompany1)->get(route('settings.general'));

        // Middleware redirects non-admin roles to dashboard
        $response->assertRedirect(route('dashboard'));
    }

    /**
     * MT-13: Non-admin users cannot update general settings.
     */
    public function test_non_admin_cannot_update_general_settings(): void
    {
        $response = $this->actingAs($this->operatorCompany1)->post(route('settings.general.update'), [
            'name' => 'Hacked Company Name',
            'timezone' => 'UTC',
        ]);

        $response->assertRedirect(route('dashboard'));

        $this->company1->refresh();
        $this->assertEquals('Company One General Settings Test', $this->company1->name);
    }

    /**
     * MT-13: User without company cannot mutate Company::first().
     */
    public function test_unlinked_user_cannot_mutate_first_company(): void
    {
        $firstCompanyBefore = Company::first();

        $response = $this->actingAs($this->unlinkedUser)->post(route('settings.general.update'), [
            'name' => 'Corrupted First Company',
            'timezone' => 'UTC',
        ]);

        $firstCompanyAfter = Company::first();
        $this->assertEquals($firstCompanyBefore->name, $firstCompanyAfter->name);
    }

    /**
     * MT-13: Company 1 Admin can update their company settings.
     */
    public function test_company1_admin_can_update_their_settings(): void
    {
        $response = $this->actingAs($this->adminCompany1)->post(route('settings.general.update'), [
            'name' => 'Company One Updated Name',
            'timezone' => 'America/Chicago',
            'email' => 'updated_c1@genset.com',
            'phone' => '+1 555 999 8888',
        ]);

        $response->assertRedirect(route('settings.general'));
        $response->assertSessionHas('success');

        $this->company1->refresh();
        $this->assertEquals('Company One Updated Name', $this->company1->name);
        $this->assertEquals('America/Chicago', $this->company1->timezone);
    }

    /**
     * MT-13: Company 2 updating settings NEVER contaminates Company 1.
     */
    public function test_company2_update_does_not_affect_company1(): void
    {
        $c1NameBefore = $this->company1->name;
        $c1TimezoneBefore = $this->company1->timezone;
        $c1EmailBefore = $this->company1->email;

        $response = $this->actingAs($this->adminCompany2)->post(route('settings.general.update'), [
            'name' => 'Company Two Renamed',
            'timezone' => 'Asia/Singapore',
            'email' => 'new_c2@genset.com',
            'phone' => '+65 6789 0123',
        ]);

        $response->assertRedirect(route('settings.general'));

        $this->company2->refresh();
        $this->assertEquals('Company Two Renamed', $this->company2->name);
        $this->assertEquals('Asia/Singapore', $this->company2->timezone);

        // Verify Company 1 is completely untouched
        $this->company1->refresh();
        $this->assertEquals($c1NameBefore, $this->company1->name);
        $this->assertEquals($c1TimezoneBefore, $this->company1->timezone);
        $this->assertEquals($c1EmailBefore, $this->company1->email);
    }
}
