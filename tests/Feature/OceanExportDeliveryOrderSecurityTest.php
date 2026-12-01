<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Models\OceanExportHbl;
use App\Models\TradePartner;
use App\Models\Port;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

class OceanExportDeliveryOrderSecurityTest extends TestCase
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

    public function test_delivery_order_renders_sanitized_operational_view_and_does_not_leak_profit_summary(): void
    {
        $company = Company::create(['name' => 'DO Security Freight Test Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $pol = Port::first();
        $pod = Port::latest()->first();
        $vessel = Vessel::first() ?? Vessel::create(['name' => 'EVER GIVEN TEST', 'code' => 'EVG123']);
        $trucker = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'APEXDRAY',
            'name'       => 'Apex Drayage Logistics Inc',
            'type'       => 'trucker',
            'phone'      => '310-555-0199',
        ]);

        $shipment = OceanExport::create([
            'company_id' => $company->id,
            'file_no'    => 'OE-SEC-2026-0001',
            'booking_no' => 'BKG-LAX-99881',
            'mbl_no'     => 'MAEU99882233',
            'pol_id'     => $pol->id,
            'pod_id'     => $pod->id,
            'vessel_id'  => $vessel->id,
            'voyage'     => '042W',
            'trucker_id' => $trucker->id,
            'post_date'  => now(),
        ]);

        OceanExportContainer::create([
            'company_id'      => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no'    => 'MSKU1234567',
            'seal_no'         => 'SL-998811',
            'weight_kg'       => 18500.00,
            'weight_lb'       => 40785.50,
            'measure_cbm'     => 58.50,
        ]);

        $response = $this->actingAs($user)->get("/ocean-export/{$shipment->id}/delivery-order");

        $response->assertStatus(200);
        $content = $response->getContent();

        // 1. Must contain standard operational Delivery Order headers
        $this->assertStringContainsString('DELIVERY ORDER', $content);
        $this->assertStringContainsString('OE-SEC-2026-0001', $content);
        $this->assertStringContainsString('BKG-LAX-99881', $content);
        $this->assertStringContainsString('MSKU1234567', $content);
        $this->assertStringContainsString('Apex Drayage Logistics Inc', $content);

        // 2. MUST STRICTLY NOT LEAK INTERNAL PROFIT SUMMARY
        $this->assertStringNotContainsString('Profit Summary', $content);
        $this->assertStringNotContainsString('ocean-export.profit-summary', $content);
        $this->assertStringNotContainsString('Net Profit', $content);
        $this->assertStringNotContainsString('Profit Share', $content);
    }

    public function test_dev_seg_view_renders_sanitized_warehouse_stuffing_guide(): void
    {
        $company = Company::create(['name' => 'DevSeg Security Freight Test Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $shipment = OceanExport::create([
            'company_id' => $company->id,
            'file_no'    => 'OE-STUFF-2026-0002',
            'booking_no' => 'BKG-STUFF-1122',
            'post_date'  => now(),
        ]);

        OceanExportContainer::create([
            'company_id'      => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no'    => 'TGHU8877665',
            'seal_no'         => 'SEAL-7766',
            'weight_kg'       => 22000.00,
        ]);

        OceanExportHbl::create([
            'company_id'      => $company->id,
            'ocean_export_id' => $shipment->id,
            'hbl_no'          => 'HBL-EXP-001',
            'shipper_name'    => 'Global Manufacturing Ltd',
            'consignee_name'  => 'Continental Retailers LLC',
            'commodity'       => 'Electronic Parts & Assemblies',
            'pkg_qty'         => 120,
            'pkg_unit'        => 'CARTONS',
            'weight_kg'       => 21500.00,
            'volume'          => 45.00,
        ]);

        $response = $this->actingAs($user)->get("/ocean-export/{$shipment->id}/dev-seg");

        $response->assertStatus(200);
        $content = $response->getContent();

        $this->assertStringContainsString('DEV/SEG - CONTAINER STUFFING GUIDE', $content);
        $this->assertStringContainsString('OE-STUFF-2026-0002', $content);
        $this->assertStringContainsString('TGHU8877665', $content);
        $this->assertStringContainsString('HBL-EXP-001', $content);

        // Strictly verify no profit summary leakage
        $this->assertStringNotContainsString('Profit Summary', $content);
        $this->assertStringNotContainsString('Net Profit', $content);
    }

    public function test_cross_tenant_access_to_delivery_order_is_blocked(): void
    {
        $companyA = Company::create(['name' => 'Company A Forwarding']);
        $companyB = Company::create(['name' => 'Company B Forwarding']);

        $userB = User::factory()->create([
            'company_id' => $companyB->id,
            'role'       => 'operator',
        ]);

        $shipmentA = OceanExport::create([
            'company_id' => $companyA->id,
            'file_no'    => 'OE-CO-A-0001',
            'booking_no' => 'BKG-CO-A-0001',
            'post_date'  => now(),
        ]);

        // User B attempts to access Company A's delivery order
        $response = $this->actingAs($userB)->get("/ocean-export/{$shipmentA->id}/delivery-order");

        // Should return 404 (Not Found in tenant scope) or 403
        $this->assertTrue(in_array($response->getStatusCode(), [403, 404]), "Cross tenant probe must be 403 or 404, got: " . $response->getStatusCode());
    }
}
