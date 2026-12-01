<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use App\Models\TradePartner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenantIsolationTest extends TestCase
{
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
    }

    /**
     * Test 1: Tenant A and Tenant B data is strictly isolated.
     */
    public function test_tenant_data_is_strictly_isolated_across_companies()
    {
        $compA = Company::firstOrCreate(['name' => 'Tenant Alpha Corp'], ['status' => 'active']);
        $compB = Company::firstOrCreate(['name' => 'Tenant Beta Logistics'], ['status' => 'active']);

        $userA = User::firstOrCreate(['email' => 'operator_alpha@example.com'], [
            'name' => 'Operator Alpha',
            'password' => bcrypt('secret123'),
            'role' => 'Admin',
            'company_id' => $compA->id,
        ]);

        $userB = User::firstOrCreate(['email' => 'operator_beta@example.com'], [
            'name' => 'Operator Beta',
            'password' => bcrypt('secret123'),
            'role' => 'Admin',
            'company_id' => $compB->id,
        ]);

        // Acting as User A, create an Invoice for Company A
        $this->actingAs($userA);
        $partnerA = TradePartner::firstOrCreate(['company_id' => $compA->id, 'name' => 'Alpha Client'], [
            'type' => 'CLIENT',
            'code' => 'CL-ALPHA',
        ]);

        $invA = Invoice::create([
            'invoice_no' => 'INV-ALPHA-' . uniqid(),
            'document_type' => 'INV',
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'invoice_date' => date('Y-m-d'),
            'bill_to_id' => $partnerA->id,
            'currency_id' => 1,
            'exchange_rate' => 1.0,
            'subtotal' => 1000.00,
            'total_amount' => 1000.00,
            'total_amount_usd' => 1000.00,
            'balance_amount' => 1000.00,
            'paid_amount' => 0.00,
        ]);

        // Verify that User A can see Invoice A
        $this->assertTrue(Invoice::where('id', $invA->id)->exists(), 'User A must see Company A invoice');

        // Switch to User B (Company B)
        $this->actingAs($userB);

        // Verify that User B CANNOT see Invoice A!
        $this->assertFalse(Invoice::where('id', $invA->id)->exists(), 'User B must NEVER see Company A invoice');

        // Acting as User B, create an Invoice for Company B
        $partnerB = TradePartner::firstOrCreate(['company_id' => $compB->id, 'name' => 'Beta Client'], [
            'type' => 'CLIENT',
            'code' => 'CL-BETA',
        ]);

        $invB = Invoice::create([
            'invoice_no' => 'INV-BETA-' . uniqid(),
            'document_type' => 'INV',
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'invoice_date' => date('Y-m-d'),
            'bill_to_id' => $partnerB->id,
            'currency_id' => 1,
            'exchange_rate' => 1.0,
            'subtotal' => 2000.00,
            'total_amount' => 2000.00,
            'total_amount_usd' => 2000.00,
            'balance_amount' => 2000.00,
            'paid_amount' => 0.00,
        ]);

        // User B sees Invoice B
        $this->assertTrue(Invoice::where('id', $invB->id)->exists(), 'User B must see Company B invoice');

        // Switch back to User A
        $this->actingAs($userA);

        // User A must NOT see Invoice B!
        $this->assertFalse(Invoice::where('id', $invB->id)->exists(), 'User A must NEVER see Company B invoice');

        // Clean up
        Invoice::withoutTenant()->whereIn('id', [$invA->id, $invB->id])->forceDelete();
    }

    /**
     * Test 2: Auto-assignment of company_id on model creation if omitted.
     */
    public function test_auto_assignment_of_company_id_on_create()
    {
        $compA = Company::firstOrCreate(['name' => 'Tenant Alpha Corp'], ['status' => 'active']);
        $userA = User::firstOrCreate(['email' => 'operator_alpha@example.com'], [
            'name' => 'Operator Alpha',
            'password' => bcrypt('secret123'),
            'role' => 'Admin',
            'company_id' => $compA->id,
        ]);

        $this->actingAs($userA);

        $partner = TradePartner::firstOrCreate(['company_id' => $compA->id, 'name' => 'Alpha Client'], [
            'type' => 'CLIENT',
            'code' => 'CL-ALPHA',
        ]);

        // Notice: 'company_id' is intentionally OMITTED here
        $inv = Invoice::create([
            'invoice_no' => 'INV-AUTO-' . uniqid(),
            'document_type' => 'INV',
            'type' => 'AR',
            'status' => 'DRAFT',
            'verification_status' => 'Pending Verification',
            'invoice_date' => date('Y-m-d'),
            'bill_to_id' => $partner->id,
            'currency_id' => 1,
            'exchange_rate' => 1.0,
            'subtotal' => 500.00,
            'total_amount' => 500.00,
            'total_amount_usd' => 500.00,
            'balance_amount' => 500.00,
            'paid_amount' => 0.00,
        ]);

        $this->assertEquals($compA->id, $inv->company_id, 'company_id must be auto-assigned from authenticated tenant user');

        $inv->forceDelete();
    }

    /**
     * Test 3: SuperAdmin bypasses tenant scope and sees global data.
     */
    public function test_superadmin_bypasses_tenant_scope()
    {
        $superAdmin = User::firstOrCreate(['email' => 'superadmin_test@fms.com'], [
            'name' => 'Platform Super Admin',
            'password' => bcrypt('secret123'),
            'role' => 'SuperAdmin',
            'company_id' => null,
        ]);

        $compA = Company::firstOrCreate(['name' => 'Tenant Alpha Corp'], ['status' => 'active']);
        $compB = Company::firstOrCreate(['name' => 'Tenant Beta Logistics'], ['status' => 'active']);

        $invA = Invoice::withoutTenant()->create([
            'company_id' => $compA->id,
            'invoice_no' => 'INV-SUPER-A-' . uniqid(),
            'document_type' => 'INV',
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'invoice_date' => date('Y-m-d'),
            'currency_id' => 1,
            'exchange_rate' => 1.0,
            'subtotal' => 100.00,
            'total_amount' => 100.00,
            'total_amount_usd' => 100.00,
            'balance_amount' => 100.00,
            'paid_amount' => 0.00,
        ]);

        $invB = Invoice::withoutTenant()->create([
            'company_id' => $compB->id,
            'invoice_no' => 'INV-SUPER-B-' . uniqid(),
            'document_type' => 'INV',
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'invoice_date' => date('Y-m-d'),
            'currency_id' => 1,
            'exchange_rate' => 1.0,
            'subtotal' => 200.00,
            'total_amount' => 200.00,
            'total_amount_usd' => 200.00,
            'balance_amount' => 200.00,
            'paid_amount' => 0.00,
        ]);

        $this->actingAs($superAdmin);

        // SuperAdmin can see BOTH invoices
        $this->assertTrue(Invoice::where('id', $invA->id)->exists(), 'SuperAdmin must see Company A invoice');
        $this->assertTrue(Invoice::where('id', $invB->id)->exists(), 'SuperAdmin must see Company B invoice');

        // Clean up
        $invA->forceDelete();
        $invB->forceDelete();
    }
}
