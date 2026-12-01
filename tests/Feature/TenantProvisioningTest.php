<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\Office;
use App\Models\GLCode;
use App\Models\BillingCode;
use App\Models\CurrencyRate;
use App\Services\TenantProvisioningService;
use Illuminate\Support\Facades\DB;

class TenantProvisioningTest extends TestCase
{
    protected $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX_audit',
            ]);
            DB::purge('sqlite');
            DB::purge('mysql');
            DB::reconnect('mysql');
        }

        $this->superAdmin = User::firstOrCreate(
            ['email' => 'superadmin_prov@test.com'],
            [
                'name' => 'Super Admin Prov',
                'password' => bcrypt('password123'),
                'role' => 'SuperAdmin',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->superAdmin->role = 'SuperAdmin';
        $this->superAdmin->status = 'Enable';
        $this->superAdmin->email_verified_at = now();
        $this->superAdmin->save();
    }

    public function test_tenant_provisioning_service_creates_complete_operational_suite()
    {
        $unique = uniqid();
        $company = Company::create([
            'name' => 'Auto Prov Test Corp ' . $unique,
            'subdomain' => 'prov-' . $unique,
            'status' => 'active',
            'is_active' => true,
            'subscription_status' => 'active',
            'storage_limit' => 5000,
            'user_limit' => 20,
            'address' => '123 Enterprise Blvd, Suite 100',
            'phone' => '+1-555-0199',
            'email' => 'contact@autoprov' . $unique . '.com',
        ]);

        $service = app(TenantProvisioningService::class);
        $result = $service->provisionTenant($company);

        // 1. Verify Head Office
        $this->assertDatabaseHas('offices', [
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Head Office',
            'is_active' => 1,
        ]);

        // 2. Verify GL Codes (45+ codes across ASSET, LIABILITY, EQUITY, REVENUE, EXPENSE)
        $glCount = GLCode::where('company_id', $company->id)->count();
        $this->assertGreaterThanOrEqual(45, $glCount);

        $this->assertDatabaseHas('gl_codes', [
            'company_id' => $company->id,
            'gl_code' => '10102',
            'name_type' => 'ASSET',
        ]);
        $this->assertDatabaseHas('gl_codes', [
            'company_id' => $company->id,
            'gl_code' => '20101',
            'name_type' => 'LIABILITY',
        ]);
        $this->assertDatabaseHas('gl_codes', [
            'company_id' => $company->id,
            'gl_code' => '30102',
            'name_type' => 'EQUITY',
        ]);
        $this->assertDatabaseHas('gl_codes', [
            'company_id' => $company->id,
            'gl_code' => '40101',
            'name_type' => 'REVENUE',
        ]);
        $this->assertDatabaseHas('gl_codes', [
            'company_id' => $company->id,
            'gl_code' => '50101',
            'name_type' => 'EXPENSE',
        ]);

        // 3. Verify Standard Billing Codes (15+ codes including OFR, AFR, TRK, THC, CUS, FSC, DGD)
        $billingCount = BillingCode::where('company_id', $company->id)->count();
        $this->assertGreaterThanOrEqual(15, $billingCount);

        $this->assertDatabaseHas('billing_codes', [
            'company_id' => $company->id,
            'code' => 'OFR',
            'revenue' => '40101',
            'cost' => '50101',
        ]);
        $this->assertDatabaseHas('billing_codes', [
            'company_id' => $company->id,
            'code' => 'AFR',
            'revenue' => '40102',
            'cost' => '50102',
        ]);
        $this->assertDatabaseHas('billing_codes', [
            'company_id' => $company->id,
            'code' => 'THC',
            'revenue' => '40106',
        ]);

        // 4. Verify Currency Rates
        $ratesCount = CurrencyRate::where('company_id', $company->id)->count();
        $this->assertGreaterThanOrEqual(4, $ratesCount);
        $this->assertDatabaseHas('currency_rates', [
            'company_id' => $company->id,
            'from_currency' => 'USD',
            'to_currency' => 'USD',
        ]);
    }

    public function test_superadmin_company_creation_triggers_auto_provisioning()
    {
        $unique = uniqid();
        $payload = [
            'company_name' => 'SuperAdmin Prov Logistics ' . $unique,
            'legal_name' => 'SuperAdmin Prov Logistics LLC',
            'company_code' => 'SPL-' . $unique,
            'country' => 'United States',
            'company_email' => 'admin@spl' . $unique . '.com',
            'company_phone' => '+1-555-8888',
            'company_address' => '789 Logistics Way',
            'admin_name' => 'Alice Admin ' . $unique,
            'admin_email' => 'alice_' . $unique . '@spl.com',
            'admin_password' => 'Password123!',
            'admin_password_confirmation' => 'Password123!',
            'company_status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10000,
            'user_limit' => 25,
            'default_language' => 'en',
            'timezone' => 'UTC',
        ];

        $response = $this->actingAs($this->superAdmin)->post(route('super-admin.companies.store'), $payload);
        $response->assertRedirect(route('super-admin.companies.index'));

        $company = Company::where('name', $payload['company_name'])->first();
        $this->assertNotNull($company);

        // Verify company is auto-provisioned
        $this->assertDatabaseHas('offices', [
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Head Office',
        ]);

        $this->assertGreaterThanOrEqual(45, GLCode::where('company_id', $company->id)->count());
        $this->assertGreaterThanOrEqual(15, BillingCode::where('company_id', $company->id)->count());
        $this->assertGreaterThanOrEqual(4, CurrencyRate::where('company_id', $company->id)->count());

        // Verify newly created admin user can load shipment create form out-of-the-box
        $adminUser = User::where('email', $payload['admin_email'])->first();
        $this->assertNotNull($adminUser);

        $oceanFormResp = $this->actingAs($adminUser)->get('/ocean-export/create');
        $oceanFormResp->assertStatus(200);
        $oceanFormResp->assertSee('Head Office');

        $airFormResp = $this->actingAs($adminUser)->get('/air-export/create');
        $airFormResp->assertStatus(200);
        $airFormResp->assertSee('Head Office');
    }

    public function test_self_registration_creates_and_auto_provisions_tenant()
    {
        auth()->logout();
        $unique = uniqid();
        $payload = [
            'name' => 'Bob Founder ' . $unique,
            'company_name' => 'Fast Cargo Global ' . $unique,
            'email' => 'bob_' . $unique . '@fastcargo.com',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ];

        $response = $this->post('/register/hidden/admin/fms/regiser', $payload);
        $response->assertSessionHasNoErrors();
        $response->assertRedirect('/dashboard');

        $user = User::where('email', $payload['email'])->first();
        $this->assertNotNull($user);
        $this->assertNotNull($user->company_id);

        $company = Company::find($user->company_id);
        $this->assertNotNull($company);
        $this->assertEquals($payload['company_name'], $company->name);

        // Verify auto-provisioning
        $this->assertDatabaseHas('offices', [
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Head Office',
        ]);

        $this->assertGreaterThanOrEqual(45, GLCode::where('company_id', $company->id)->count());
        $this->assertGreaterThanOrEqual(15, BillingCode::where('company_id', $company->id)->count());
        $this->assertGreaterThanOrEqual(4, CurrencyRate::where('company_id', $company->id)->count());
    }
}
