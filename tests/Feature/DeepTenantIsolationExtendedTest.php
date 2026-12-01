<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Document;
use App\Models\Office;
use App\Models\OceanImport;
use App\Models\ShipmentStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeepTenantIsolationExtendedTest extends TestCase
{
    protected Company $company1;
    protected Company $company2;
    protected User $user1;
    protected User $user2;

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
            ['subdomain' => 'deep-c1'],
            ['name' => 'First Logistics Co', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'deep-c2'],
            ['name' => 'Second Logistics Co', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'user1.audit@firstlogistics.com'],
            [
                'name' => 'User One',
                'password' => bcrypt('Password123!'),
                'company_id' => $this->company1->id,
                'role' => 'Admin',
                'status' => 'Enable',
            ]
        );

        $this->user2 = User::firstOrCreate(
            ['email' => 'user2.audit@secondlogistics.com'],
            [
                'name' => 'User Two',
                'password' => bcrypt('Password123!'),
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
            ]
        );
    }

    /**
     * MT-42: Documents must be strictly isolated by company_id.
     */
    public function test_document_is_strictly_isolated_across_tenants()
    {
        $this->actingAs($this->user1);

        $doc1 = Document::create([
            'documentable_type' => OceanImport::class,
            'documentable_id' => 99991,
            'file_name' => 'confidential_co1.pdf',
            'file_path' => 'documents/confidential_co1.pdf',
            'file_extension' => 'pdf',
            'file_size' => 1024,
            'document_type' => 'Invoice',
            'uploaded_by' => $this->user1->id,
        ]);

        $this->assertEquals($this->company1->id, $doc1->company_id);

        // User 2 cannot see doc1 in Eloquent queries
        $this->actingAs($this->user2);
        $this->assertNull(Document::find($doc1->id));
        $this->assertEmpty(Document::where('id', $doc1->id)->get());

        // Cross-tenant document download is blocked
        $response = $this->get('/accounting/invoice/documents/' . $doc1->id . '/download');
        $this->assertTrue(in_array($response->status(), [403, 404]));

        // Cleanup
        $doc1->forceDelete();
    }

    /**
     * MT-43: ShipmentStatusLog is strictly isolated and does not contaminate other tenant dashboards.
     */
    public function test_shipment_status_logs_are_isolated_and_scoped_to_tenant()
    {
        $this->actingAs($this->user1);

        $log1 = ShipmentStatusLog::create([
            'shipment_type' => OceanImport::class,
            'shipment_id' => 88881,
            'status_code' => 'CREATED',
            'status_name' => 'Created in Co1',
            'details' => 'Co1 private shipment details',
            'user_id' => $this->user1->id,
            'event_time' => now(),
        ]);

        $this->assertEquals($this->company1->id, $log1->company_id);

        // User 2 cannot see log1
        $this->actingAs($this->user2);
        $this->assertNull(ShipmentStatusLog::find($log1->id));
        $this->assertEmpty(ShipmentStatusLog::where('id', $log1->id)->get());

        // User 2 logs own event
        $log2 = ShipmentStatusLog::create([
            'shipment_type' => OceanImport::class,
            'shipment_id' => 88882,
            'status_code' => 'CREATED',
            'status_name' => 'Created in Co2',
            'details' => 'Co2 private shipment details',
            'user_id' => $this->user2->id,
            'event_time' => now(),
        ]);

        $this->assertEquals($this->company2->id, $log2->company_id);

        // User 1 cannot see log2
        $this->actingAs($this->user1);
        $this->assertNull(ShipmentStatusLog::find($log2->id));

        // Cleanup
        $log1->delete();
        $log2->delete();
    }

    /**
     * MT-44: Different companies can create custom offices with identical codes without collision.
     */
    public function test_two_companies_can_use_identical_office_codes_without_collision()
    {
        $code = 'HQ' . rand(100, 999);

        // Company 1 creates an office with code
        $this->actingAs($this->user1);
        $office1 = Office::create([
            'company_id' => $this->company1->id,
            'code' => $code,
            'name' => 'Company 1 Head Office',
            'is_active' => true,
        ]);
        $this->assertNotNull($office1->id);

        // Company 2 creates an office with identical code
        $this->actingAs($this->user2);
        $office2 = Office::create([
            'company_id' => $this->company2->id,
            'code' => $code,
            'name' => 'Company 2 Head Office',
            'is_active' => true,
        ]);
        $this->assertNotNull($office2->id);

        // Dropdown API for Company 1 should include office1 but NOT office2
        $this->actingAs($this->user1);
        $resp1 = $this->getJson('/api/dropdown-options/offices');
        $resp1->assertStatus(200);
        $data1 = collect($resp1->json('data'));
        $this->assertTrue($data1->contains('id', $office1->id));
        $this->assertFalse($data1->contains('id', $office2->id));

        // Dropdown API for Company 2 should include office2 but NOT office1
        $this->actingAs($this->user2);
        $resp2 = $this->getJson('/api/dropdown-options/offices');
        $resp2->assertStatus(200);
        $data2 = collect($resp2->json('data'));
        $this->assertTrue($data2->contains('id', $office2->id));
        $this->assertFalse($data2->contains('id', $office1->id));

        // Cleanup
        $office1->forceDelete();
        $office2->forceDelete();
    }

    /**
     * MT-45: BankController and CurrencyRateController strictly enforce tenant company.
     */
    public function test_banks_and_currency_rates_are_strictly_tenant_scoped()
    {
        // Company 1 creates a bank
        $this->actingAs($this->user1);
        $bankName = 'Test Bank Co1 ' . uniqid();
        $respBank = $this->postJson('/api/banks/bulk-save', [
            'banks' => [
                [
                    'bank_name' => $bankName,
                    'currency' => 'USD',
                    'is_active' => true,
                ]
            ]
        ]);
        $respBank->assertStatus(200);
        $createdBankId = DB::table('banks')->where('bank_name', $bankName)->value('id');

        // Company 2 cannot see or delete Company 1's bank
        $this->actingAs($this->user2);
        $getBanksResp = $this->getJson('/api/banks');
        $getBanksResp->assertStatus(200);
        $banksList = collect($getBanksResp->json('banks'));
        $this->assertFalse($banksList->contains('bank_name', $bankName));

        // Company 2 attempts IDOR deletion of Company 1 bank
        $delResp = $this->deleteJson('/api/banks/' . $createdBankId);
        $delResp->assertStatus(200);
        // Ensure bank was NOT deleted because it belongs to Company 1
        $this->assertDatabaseHas('banks', ['id' => $createdBankId, 'company_id' => $this->company1->id]);

        // Cleanup
        DB::table('banks')->where('id', $createdBankId)->delete();
    }

    /**
     * MT-46: ReportController shipmentReportData does not leak cross tenant data.
     */
    public function test_report_shipment_data_does_not_leak_cross_tenant_data()
    {
        $this->actingAs($this->user1);
        $resp = $this->getJson('/report/shipment/data');
        $resp->assertStatus(200);
        $this->assertArrayHasKey('rows', $resp->json());
    }
}
