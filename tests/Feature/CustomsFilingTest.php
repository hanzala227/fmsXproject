<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanImport;
use App\Models\OceanImportHbl;
use App\Models\OceanExport;
use App\Models\IsfFiling;
use App\Models\AmsFiling;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

class CustomsFilingTest extends TestCase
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

    public function test_creates_isf_10_filing_draft_with_mandatory_elements(): void
    {
        $company = Company::create(['name' => 'Customs Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OIM-CUSTOMS-ISF-1',
            'mbl_no'     => 'COSU9988776655',
            'status'     => 'Booking Created',
        ]);

        $hbl = OceanImportHbl::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'hbl_no'          => 'HBL-ISF-001',
        ]);

        $payload = [
            'filing_type'                 => 'ISF-10',
            'importer_of_record_no'       => '12-345678900',
            'consignee_no'                => '98-765432100',
            'buyer_name'                  => 'Apex American Importers LLC',
            'buyer_address'               => '100 Wall Street, New York, NY 10005',
            'seller_name'                 => 'Shenzhen Electronics Export Co',
            'seller_address'              => 'Building 4, Science Park, Nanshan, Shenzhen',
            'manufacturer_name'           => 'Foxlink Precision Components',
            'manufacturer_address'        => 'Foxlink Industrial Zone, Dongguan, China',
            'ship_to_name'                => 'Apex Logistics Distribution Hub',
            'ship_to_address'             => '500 Logistics Way, Long Beach, CA 90802',
            'container_stuffing_location' => 'Yantian Port CFS Ramp 2',
            'consolidator_name'           => 'Apex Global Consolidation Ltd',
            'country_of_origin'           => 'CN',
            'hts_code'                    => '8504.40',
            'bill_of_lading_no'           => 'COSU9988776655',
            'carrier_scac'                => 'COSU',
            'ocean_import_id'             => $shipment->id,
            'ocean_import_hbl_id'         => $hbl->id,
        ];

        $response = $this->actingAs($user)->postJson('/api/isf-filings', $payload);

        $response->assertStatus(201);
        $response->assertJson([
            'success' => true,
            'data'    => [
                'company_id'            => $company->id,
                'status'                => 'DRAFT',
                'importer_of_record_no' => '12-345678900',
                'hts_code'              => '8504.40',
            ],
        ]);

        $filingId = $response->json('data.id');
        $this->assertNotNull($filingId);

        $filing = IsfFiling::find($filingId);
        $this->assertStringStartsWith('ISF-', $filing->transaction_number);
    }

    public function test_submits_isf_filing_to_cbp_and_updates_shipment_isf_number(): void
    {
        $company = Company::create(['name' => 'Customs Submit Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OIM-CUSTOMS-ISF-2',
            'mbl_no'     => 'MAEU1122334455',
            'status'     => 'Booking Created',
        ]);

        $txNumber = 'ISF-' . date('Ymd') . '-' . uniqid();
        $filing = IsfFiling::create([
            'company_id'            => $company->id,
            'user_id'               => $user->id,
            'ocean_import_id'       => $shipment->id,
            'transaction_number'    => $txNumber,
            'filing_type'           => 'ISF-10',
            'status'                => 'DRAFT',
            'importer_of_record_no' => '12-345678900',
            'buyer_name'            => 'Apex Importers',
            'seller_name'           => 'Shenzhen Electronics',
            'manufacturer_name'     => 'Dongguan Factory',
            'country_of_origin'     => 'CN',
            'hts_code'              => '8471.30',
            'bill_of_lading_no'     => 'MAEU1122334455',
            'carrier_scac'          => 'MAEU',
        ]);

        $response = $this->actingAs($user)->postJson("/api/isf-filings/{$filing->id}/submit");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data'    => [
                'status'            => 'ACCEPTED',
                'cbp_response_code' => '3Z',
            ],
        ]);

        // Verify shipment ISF tracking updated
        $shipment->refresh();
        $this->assertEquals($txNumber, $shipment->isf_no);
        $this->assertNotNull($shipment->isf_matched_date);
    }

    public function test_creates_and_submits_ams_ocean_manifest(): void
    {
        $company = Company::create(['name' => 'AMS Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $shipment = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OEX-CUSTOMS-AMS-1',
            'mbl_no'     => 'ONEY7766554433',
            'status'     => 'Booking Created',
        ]);

        $payload = [
            'scac_code'         => 'ONEY',
            'master_bl_no'      => 'ONEY7766554433',
            'vessel_name'       => 'ONE APUS',
            'voyage_no'         => '0012E',
            'port_of_loading'   => 'USLAX',
            'port_of_discharge' => 'JPTYO',
            'piece_count'       => 500,
            'gross_weight_kg'   => 15000.50,
            'cargo_description' => 'AUTO PARTS AND ELECTRICAL ACCESSORIES',
            'container_numbers' => ['ONEU1234567', 'ONEU7654321'],
            'seal_numbers'      => ['SL1001', 'SL1002'],
            'ocean_export_id'   => $shipment->id,
        ];

        $response = $this->actingAs($user)->postJson('/api/ams-filings', $payload);
        $response->assertStatus(201);
        $filingId = $response->json('data.id');

        // Submit to CBP ACE
        $submitResponse = $this->actingAs($user)->postJson("/api/ams-filings/{$filingId}/submit");
        $submitResponse->assertStatus(200);
        $submitResponse->assertJson([
            'success' => true,
            'data'    => [
                'status'          => 'ACCEPTED',
                'cbp_status_code' => '1C',
            ],
        ]);

        $shipment->refresh();
        $this->assertNotEmpty($shipment->ams_no);
    }

    public function test_customs_filings_strictly_enforce_tenant_isolation(): void
    {
        $companyA = Company::create(['name' => 'Customs Tenant A ' . uniqid(), 'status' => 'active']);
        $companyB = Company::create(['name' => 'Customs Tenant B ' . uniqid(), 'status' => 'active']);

        $userB = User::factory()->create(['company_id' => $companyB->id]);

        $filingA = IsfFiling::create([
            'company_id'            => $companyA->id,
            'transaction_number'    => 'ISF-CONF-' . uniqid(),
            'importer_of_record_no' => '11-111111100',
            'country_of_origin'     => 'VN',
            'hts_code'              => '6109.10',
            'bill_of_lading_no'     => 'BL-SECRET-A',
            'carrier_scac'          => 'MSKU',
            'status'                => 'DRAFT',
        ]);

        // User B attempts to access Company A's ISF filing
        $response = $this->actingAs($userB)->getJson("/api/isf-filings/{$filingA->id}");
        $response->assertStatus(404);

        // User B attempts to submit Company A's ISF filing
        $submitResponse = $this->actingAs($userB)->postJson("/api/isf-filings/{$filingA->id}/submit");
        $submitResponse->assertStatus(404);

        // User B attempts to delete Company A's ISF filing
        $deleteResponse = $this->actingAs($userB)->deleteJson("/api/isf-filings/{$filingA->id}");
        $deleteResponse->assertStatus(404);
    }
}
