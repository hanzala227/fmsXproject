<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanImport;
use App\Models\OceanImportHbl;
use App\Models\OceanImportContainer;
use App\Models\TradePartner;
use App\Models\Port;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

class OceanImportArrivalNoticeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $dbName = 'freightX_audit';
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $dbName,
        ]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_arrival_notice_endpoint_returns_200_and_arrival_notice_document(): void
    {
        $company = Company::create(['name' => 'Arrival Notice Test Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $pol = Port::first();
        $pod = Port::latest()->first();
        $vessel = Vessel::first() ?? Vessel::create(['name' => 'COSCO SHIPPING PLANET', 'code' => 'CSPLANET']);

        $consignee = TradePartner::create([
            'company_id'      => $company->id,
            'code'            => 'CONTEST01',
            'name'            => 'Global Retail Import LLC',
            'type'            => 'customer',
            'billing_address' => '456 Harbor Blvd',
            'city'            => 'Long Beach',
            'state'           => 'CA',
        ]);

        $shipper = TradePartner::create([
            'company_id'      => $company->id,
            'code'            => 'SHIPTEST01',
            'name'            => 'Shenzhen Electronics Ltd',
            'type'            => 'vendor',
            'billing_address' => '12 High Tech Park',
            'city'            => 'Shenzhen',
            'state'           => 'Guangdong',
        ]);

        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id'            => $company->id,
            'file_no'               => 'OIM-AUDIT-AN-001',
            'mbl_no'                => 'COSU1234567890',
            'vessel_id'             => $vessel->id,
            'voyage'                => '024W',
            'pol_id'                => $pol ? $pol->id : null,
            'pod_id'                => $pod ? $pod->id : null,
            'eta'                   => '2026-11-28',
            'etd'                   => '2026-11-12',
            'consignee_id'          => $consignee->id,
            'shipper_id'            => $shipper->id,
            'status'                => 'Arrived',
        ]);

        $hbl = OceanImportHbl::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'hbl_no'          => 'HBL-AN-TEST-9988',
            'consignee_id'    => $consignee->id,
            'shipper_id'      => $shipper->id,
            'last_free_day'   => '2026-12-02',
        ]);

        $container = OceanImportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'container_no'    => 'TGHU9876543',
            'seal_no'         => 'SL887766',
            'pkg_qty'         => 450,
            'weight_kg'       => 12500.00,
            'measure_cbm'     => 52.40,
            'lfd'             => '2026-12-02',
        ]);

        // Test arrival-notice route alias
        $response = $this->actingAs($user)->get("/ocean-import/{$shipment->id}/arrival-notice");
        $response->assertStatus(200);
        $response->assertSee('ARRIVAL NOTICE / FREIGHT INVOICE', false);
        $response->assertSee('Arrival Notice Test Co', false);
        $response->assertSee('COSU1234567890', false);
        $response->assertSee('Global Retail Import LLC', false);
        $response->assertSee('TGHU9876543', false);

        // Test batch-print-view route
        $batchResponse = $this->actingAs($user)->get("/ocean-import/{$shipment->id}/batch-print-view");
        $batchResponse->assertStatus(200);
        $batchResponse->assertSee('ARRIVAL NOTICE / FREIGHT INVOICE', false);
    }

    public function test_arrival_notice_filters_by_specific_hbl(): void
    {
        $company = Company::create(['name' => 'HBL Filtering Test Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OIM-AUDIT-MULTI-HBL-1',
            'mbl_no'     => 'MAEU987123456',
            'status'     => 'Arrived',
        ]);

        $consigneeA = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'ALPHACON',
            'name'       => 'Alpha Distribution USA',
            'type'       => 'customer',
        ]);

        $consigneeB = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'BETACON',
            'name'       => 'Beta Apparel Stores',
            'type'       => 'customer',
        ]);

        $hblA = OceanImportHbl::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'hbl_no'          => 'HBL-TARGET-ALPHA',
            'consignee_id'    => $consigneeA->id,
        ]);

        $hblB = OceanImportHbl::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'hbl_no'          => 'HBL-TARGET-BETA',
            'consignee_id'    => $consigneeB->id,
        ]);

        // Request with filter for HBL Alpha only
        $response = $this->actingAs($user)->get("/ocean-import/{$shipment->id}/batch-print-view?hbl_ids={$hblA->id}");
        $response->assertStatus(200);
        $response->assertSee('HBL-TARGET-ALPHA');
        $response->assertSee('Alpha Distribution USA');
        $response->assertDontSee('HBL-TARGET-BETA');
    }

    public function test_arrival_notice_enforces_tenant_isolation_fails_closed(): void
    {
        $companyA = Company::create(['name' => 'Company A Imports']);
        $companyB = Company::create(['name' => 'Company B Imports']);

        $userB = User::factory()->create([
            'company_id' => $companyB->id,
            'role'       => 'operator',
        ]);

        $shipmentA = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $companyA->id,
            'file_no'    => 'OIM-TENANT-SECRET-99',
            'mbl_no'     => 'ONE999888777',
            'status'     => 'Arrived',
        ]);

        // User B from Company B attempts to access Company A's arrival notice
        $response = $this->actingAs($userB)->get("/ocean-import/{$shipmentA->id}/arrival-notice");

        // Fails closed with 404
        $response->assertStatus(404);
    }
}
