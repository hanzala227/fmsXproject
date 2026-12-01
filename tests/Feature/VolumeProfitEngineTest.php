<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TradePartner;
use App\Models\Quotation;
use App\Models\Charge;
use App\Models\Invoice;
use App\Models\Currency;
use Illuminate\Support\Facades\DB;

class VolumeProfitEngineTest extends TestCase
{
    protected $companyA;
    protected $companyB;
    protected $userA;
    protected $userB;
    protected $partnerA;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX_report_fresh_v8',
            ]);
            DB::purge('sqlite');
            DB::purge('mysql');
            DB::reconnect('mysql');
        }

        $this->companyA = Company::firstOrCreate(
            ['subdomain' => 'vp-corp-a'],
            ['name' => 'VP Test Corp A', 'status' => 'active', 'is_active' => true]
        );

        $this->companyB = Company::firstOrCreate(
            ['subdomain' => 'vp-corp-b'],
            ['name' => 'VP Test Corp B', 'status' => 'active', 'is_active' => true]
        );

        $this->userA = User::firstOrCreate(
            ['email' => 'vp_operator_a@test.com'],
            [
                'name' => 'VP Operator A',
                'password' => bcrypt('password123'),
                'company_id' => $this->companyA->id,
                'role' => 'Operator',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->userA->company_id = $this->companyA->id;
        $this->userA->status = 'Enable';
        $this->userA->save();

        $this->userB = User::firstOrCreate(
            ['email' => 'vp_operator_b@test.com'],
            [
                'name' => 'VP Operator B',
                'password' => bcrypt('password123'),
                'company_id' => $this->companyB->id,
                'role' => 'Operator',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->userB->company_id = $this->companyB->id;
        $this->userB->status = 'Enable';
        $this->userB->save();

        $this->partnerA = TradePartner::firstOrCreate(
            ['company_id' => $this->companyA->id, 'code' => 'VP-PART-A'],
            [
                'name' => 'Global Shipper Corp',
                'type' => 'CUSTOMER',
                'status' => 'BUSINESS',
            ]
        );

        Quotation::where('company_id', $this->companyA->id)->delete();
        Invoice::where('company_id', $this->companyA->id)->delete();
    }

    public function test_volume_profit_engine_isolates_quotes_from_realized_financials()
    {
        $unique = uniqid();

        // 1. Create a non-invoiced quotation of $50,000 for Company A
        $quote = Quotation::create([
            'company_id' => $this->companyA->id,
            'quote_no' => 'Q-VP-' . $unique,
            'customer_id' => $this->partnerA->id,
            'shipping_type' => 'Ocean Export',
            'quote_date' => now()->toDateString(),
            'status' => 'Pending',
        ]);

        Charge::create([
            'chargeable_type' => Quotation::class,
            'chargeable_id' => $quote->id,
            'company_id' => $this->companyA->id,
            'type' => 'AR',
            'charge_name' => 'Ocean Freight Quoted',
            'total_amount' => 50000.00,
        ]);

        // 2. Query Realized mode: Must show 0.00 profit (quote is not invoiced)
        $realizedResp = $this->actingAs($this->userA)->getJson(route('report.volume-profit.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $realizedResp->assertStatus(200);
        $this->assertEquals(0.00, $realizedResp->json('summary.total_revenue'));
        $this->assertEquals(0.00, $realizedResp->json('summary.gross_profit'));

        // 3. Query Pipeline mode: Must show $50,000 potential revenue
        $pipelineResp = $this->actingAs($this->userA)->getJson(route('report.volume-profit.data', [
            'source' => 'pipeline',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $pipelineResp->assertStatus(200);
        $this->assertEquals(50000.00, $pipelineResp->json('summary.total_revenue'));

        // 4. Now create actual posted AR Invoice ($12,000) and AP Invoice ($8,000)
        $usd = Currency::where('code', 'USD')->first();
        $currId = $usd?->id ?? 1;

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'INV-AR-' . $unique,
            'type' => 'AR',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'total_amount' => 12000.00,
            'total_amount_usd' => 12000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'INV-AP-' . $unique,
            'type' => 'AP',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'total_amount' => 8000.00,
            'total_amount_usd' => 8000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        // 5. Query Realized mode again: Must reflect actual posted accounting numbers ($12,000 revenue, $8,000 cost, $4,000 profit)
        $realizedAfterResp = $this->actingAs($this->userA)->getJson(route('report.volume-profit.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $realizedAfterResp->assertStatus(200);
        $this->assertEquals(12000.00, $realizedAfterResp->json('summary.total_revenue'));
        $this->assertEquals(8000.00, $realizedAfterResp->json('summary.total_cost'));
        $this->assertEquals(4000.00, $realizedAfterResp->json('summary.gross_profit'));

        // 6. Cross-tenant check: Company B operator must see 0.00
        $compBResp = $this->actingAs($this->userB)->getJson(route('report.volume-profit.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $compBResp->assertStatus(200);
        $this->assertEquals(0.00, $compBResp->json('summary.total_revenue'));
        $this->assertEquals(0.00, $compBResp->json('summary.gross_profit'));
    }

    public function test_volume_profit_chart_data_supports_realized_and_pipeline_with_tenant_isolation()
    {
        $unique = uniqid();
        $currId = Currency::where('code', 'USD')->first()?->id ?? 1;

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'CHART-AR-' . $unique,
            'type' => 'AR',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'total_amount' => 15000.00,
            'total_amount_usd' => 15000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'CHART-AP-' . $unique,
            'type' => 'AP',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'total_amount' => 9000.00,
            'total_amount_usd' => 9000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        $resp = $this->actingAs($this->userA)->getJson(route('report.volume-profit-chart.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $resp->assertStatus(200);
        $this->assertEquals(15000.00, $resp->json('summary.total_revenue'));
        $this->assertEquals(9000.00, $resp->json('summary.total_cost'));
        $this->assertEquals(6000.00, $resp->json('summary.gross_profit'));
        $this->assertEquals(2, $resp->json('summary.shipment_count'));

        // Cross-tenant: Company B operator must see $0.00
        $compBResp = $this->actingAs($this->userB)->getJson(route('report.volume-profit-chart.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $compBResp->assertStatus(200);
        $this->assertEquals(0.00, $compBResp->json('summary.total_revenue'));
        $this->assertEquals(0.00, $compBResp->json('summary.gross_profit'));
    }

    public function test_advanced_report_data_supports_realized_and_pipeline_with_tenant_isolation()
    {
        $unique = uniqid();
        $currId = Currency::where('code', 'USD')->first()?->id ?? 1;

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'ADV-AR-' . $unique,
            'type' => 'AR',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'total_amount' => 20000.00,
            'total_amount_usd' => 20000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'ADV-AP-' . $unique,
            'type' => 'AP',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'total_amount' => 11000.00,
            'total_amount_usd' => 11000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        $resp = $this->actingAs($this->userA)->getJson(route('report.advanced.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $resp->assertStatus(200);
        $this->assertEquals(20000.00, $resp->json('summary.total_revenue'));
        $this->assertEquals(11000.00, $resp->json('summary.total_cost'));
        $this->assertEquals(9000.00, $resp->json('summary.gross_profit'));
        $this->assertEquals(2, $resp->json('summary.total_count'));

        // Cross-tenant: Company B operator must see $0.00
        $compBResp = $this->actingAs($this->userB)->getJson(route('report.advanced.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $compBResp->assertStatus(200);
        $this->assertEquals(0.00, $compBResp->json('summary.total_revenue'));
        $this->assertEquals(0.00, $compBResp->json('summary.gross_profit'));
    }

    public function test_volume_profit_report_cbm_fallback_and_deduplication()
    {
        $unique = uniqid();
        $currId = Currency::where('code', 'USD')->first()?->id ?? 1;

        // Create an Air Export shipment with gross_weight = 1250 kg and null volume_cbm
        $airExport = \App\Models\AirExport::create([
            'company_id' => $this->companyA->id,
            'file_no' => 'AE-TEST-' . $unique,
            'job_no' => 'AE-TEST-' . $unique,
            'gross_weight' => 1250,
            'status' => 'In-Transit',
        ]);

        // Customer AR Invoice
        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'INV-AE-AR-' . $unique,
            'type' => 'AR',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'invoiceable_type' => \App\Models\AirExport::class,
            'invoiceable_id' => $airExport->id,
            'total_amount' => 5000.00,
            'total_amount_usd' => 5000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        // Carrier AP Invoice for the SAME shipment
        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'INV-AE-AP-' . $unique,
            'type' => 'AP',
            'status' => 'Posted',
            'currency_id' => $currId,
            'payable_to' => 'Lufthansa Cargo Test',
            'invoiceable_type' => \App\Models\AirExport::class,
            'invoiceable_id' => $airExport->id,
            'total_amount' => 3500.00,
            'total_amount_usd' => 3500.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        $resp = $this->actingAs($this->userA)->getJson(route('report.volume-profit.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $resp->assertStatus(200);

        // 1250 kg / 166.67 = 7.50 CBM
        // Volume must NOT be doubled (7.50 + 7.50 = 15.00), it must be attributed to the AR customer line exactly once
        $this->assertEquals(7.50, $resp->json('summary.total_volume'));
        $this->assertEquals(5000.00, $resp->json('summary.total_revenue'));
        $this->assertEquals(3500.00, $resp->json('summary.total_cost'));
        $this->assertEquals(1500.00, $resp->json('summary.gross_profit'));
        $this->assertEquals(2, $resp->json('summary.shipment_count')); // Total 2 invoices

        $rows = collect($resp->json('rows'));
        $customerRow = $rows->firstWhere('partner', 'Global Shipper Corp');
        $carrierRow = $rows->firstWhere('partner', 'Lufthansa Cargo Test');

        $this->assertNotNull($customerRow);
        $this->assertEquals(7.50, $customerRow['volume_cbm']);
        $this->assertEquals(1250.00, $customerRow['weight_kg']);
        $this->assertEquals(1, $customerRow['count']);

        $this->assertNotNull($carrierRow);
        $this->assertEquals(0.00, $carrierRow['volume_cbm']);
        $this->assertEquals(0.00, $carrierRow['weight_kg']);
        $this->assertEquals(1, $carrierRow['count']);
    }

    public function test_employee_performance_engine_supports_realized_and_pipeline_with_tenant_isolation()
    {
        $unique = uniqid();
        $usd = Currency::where('code', 'USD')->first();
        $currId = $usd?->id ?? 1;

        // 1. Create a shipment for Company A assigned to User A
        $airExport = \App\Models\AirExport::create([
            'company_id' => $this->companyA->id,
            'file_no' => 'AE-EMP-' . $unique,
            'job_no' => 'AE-EMP-' . $unique,
            'status' => 'In-Transit',
            'customer_id' => $this->partnerA->id,
            'dm_sales_person_id' => $this->userA->id,
            'gross_weight' => 1250.00,
        ]);

        // 2. AR Invoice ($8,000) and AP Invoice ($5,000) for User A
        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'INV-EMP-AR-' . $unique,
            'type' => 'AR',
            'status' => 'Posted',
            'currency_id' => $currId,
            'bill_to_id' => $this->partnerA->id,
            'invoiceable_type' => \App\Models\AirExport::class,
            'invoiceable_id' => $airExport->id,
            'total_amount' => 8000.00,
            'total_amount_usd' => 8000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        Invoice::create([
            'company_id' => $this->companyA->id,
            'invoice_no' => 'BILL-EMP-AP-' . $unique,
            'type' => 'AP',
            'status' => 'Posted',
            'currency_id' => $currId,
            'payable_to' => 'Carrier Test',
            'invoiceable_type' => \App\Models\AirExport::class,
            'invoiceable_id' => $airExport->id,
            'total_amount' => 5000.00,
            'total_amount_usd' => 5000.00,
            'exchange_rate' => 1.00,
            'invoice_date' => now()->toDateString(),
        ]);

        // 3. Query Realized mode for User A (Company A)
        $realizedResp = $this->actingAs($this->userA)->getJson(route('report.employee-performance.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $realizedResp->assertStatus(200);
        $this->assertEquals(8000.00, $realizedResp->json('summary.total_revenue'));
        $this->assertEquals(5000.00, $realizedResp->json('summary.total_cost'));
        $this->assertEquals(3000.00, $realizedResp->json('summary.gross_profit'));
        $this->assertEquals(7.50, $realizedResp->json('summary.total_volume'));
        $this->assertEquals(2, $realizedResp->json('summary.shipment_count'));

        $rows = collect($realizedResp->json('rows'));
        $this->assertCount(1, $rows);
        $empRow = $rows->first();
        $this->assertEquals($this->userA->id, $empRow['employee_id']);
        $this->assertEquals(8000.00, $empRow['revenue']);
        $this->assertEquals(5000.00, $empRow['cost']);
        $this->assertEquals(3000.00, $empRow['profit']);
        $this->assertEquals(7.50, $empRow['volume_cbm']);

        // Check charts breakdown
        $breakdown = collect($realizedResp->json('by_shipping_type'));
        $aeBreakdown = $breakdown->firstWhere('label', 'Air Export');
        $this->assertNotNull($aeBreakdown);
        $this->assertEquals(8000.00, $aeBreakdown['revenue']);
        $this->assertEquals(5000.00, $aeBreakdown['cost']);
        $this->assertEquals(3000.00, $aeBreakdown['profit']);

        // 4. Multi-tenant isolation test: User B (Company B) must NOT see Company A's data
        $tenantBResp = $this->actingAs($this->userB)->getJson(route('report.employee-performance.data', [
            'source' => 'realized',
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));

        $tenantBResp->assertStatus(200);
        $this->assertEquals(0.00, $tenantBResp->json('summary.total_revenue'));
        $this->assertEquals(0.00, $tenantBResp->json('summary.gross_profit'));
        $this->assertCount(0, $tenantBResp->json('rows'));
    }

    public function test_container_storage_print_and_sales_filter_robustness()
    {
        // 1. Container storage print must accept array, JSON string, or comma-separated departments without throwing TypeError
        $respArray = $this->actingAs($this->userA)->get(route('report.container-storage.print', [
            'departments' => ['Ocean Import', 'Ocean Export'],
            'party_id' => $this->partnerA->id,
            'party_type' => 'customer',
        ]));
        $respArray->assertStatus(200);

        $respCsvString = $this->actingAs($this->userA)->get(route('report.container-storage.print', [
            'departments' => 'Ocean Import,Ocean Export',
            'party_id' => $this->partnerA->id,
            'party_type' => 'customer',
        ]));
        $respCsvString->assertStatus(200);

        // 2. Volume & Profit Report sales_person_id filter in realized mode
        $vpFilteredResp = $this->actingAs($this->userA)->getJson(route('report.volume-profit.data', [
            'source' => 'realized',
            'sales_person_id' => 999999, // Non-existent sales person
            'date_from' => now()->subDays(30)->toDateString(),
            'date_to' => now()->addDays(30)->toDateString(),
        ]));
        $vpFilteredResp->assertStatus(200);
        $this->assertEquals(0.00, $vpFilteredResp->json('summary.total_revenue'));
        $this->assertEquals(0, $vpFilteredResp->json('summary.shipment_count'));

        // 3. User Log multi-tenant isolation
        \App\Models\ActivityLog::create([
            'company_id' => $this->companyA->id,
            'user_id' => $this->userA->id,
            'action' => 'login',
            'description' => 'User logged in',
        ]);

        $logRespA = $this->actingAs($this->userA)->getJson(route('report.user-log.data'));
        $logRespA->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, count($logRespA->json('rows')));

        $logRespB = $this->actingAs($this->userB)->getJson(route('report.user-log.data'));
        $logRespB->assertStatus(200);
        // Company B has no logs for user A
        $userARowsInB = collect($logRespB->json('rows'))->where('user_id', $this->userA->id);
        $this->assertCount(0, $userARowsInB);
    }
}
