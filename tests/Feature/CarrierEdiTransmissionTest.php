<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Models\AirExport;
use App\Models\TradePartner;
use App\Models\Port;
use App\Models\Vessel;
use App\Models\EdiTransmission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CarrierEdiTransmissionTest extends TestCase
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

    public function test_transmits_iftmin_shipping_instructions_to_carrier_mailbox(): void
    {
        Storage::fake('local');

        $company = Company::create(['name' => 'EDI Carrier Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $carrier = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'MSK-TEST',
            'name'       => 'Maersk Line A/S',
            'type'       => 'CARRIER',
        ]);

        $pol = Port::first();
        $pod = Port::latest()->first();
        $vessel = Vessel::first() ?? Vessel::create(['name' => 'MAERSK MC-KINNEY MOLLER', 'code' => 'MMOLLER']);

        $shipment = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OEX-EDI-IFTMIN-' . uniqid(),
            'booking_no' => 'BKG-MAEU-' . rand(10000, 99999),
            'mbl_no'     => 'MAEU123456789',
            'carrier_id' => $carrier->id,
            'vessel_id'  => $vessel->id,
            'voyage'     => '2601W',
            'pol_id'     => $pol ? $pol->id : null,
            'pod_id'     => $pod ? $pod->id : null,
            'etd'        => '2026-12-01',
            'eta'        => '2026-12-20',
            'status'     => 'Confirmed',
        ]);

        OceanExportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no'    => 'MSKU9988776',
            'seal_no'         => 'SL9988',
            'pkg_qty'         => 350,
            'weight_kg'       => 14500.00,
            'measure_cbm'     => 58.20,
        ]);

        // Transmit IFTMIN to carrier mailbox
        $response = $this->actingAs($user)->postJson("/edi/ocean-export/{$shipment->id}/iftmin/transmit", [
            'protocol' => 'SFTP',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success'      => true,
            'transmission' => [
                'company_id'   => $company->id,
                'message_type' => 'IFTMIN',
                'status'       => 'DELIVERED',
                'ack_code'     => 'CONTRL',
            ],
        ]);

        // Verify DB persistence
        $tx = EdiTransmission::where('shipment_id', $shipment->id)
            ->where('message_type', 'IFTMIN')
            ->first();

        $this->assertNotNull($tx);
        $this->assertEquals('DELIVERED', $tx->status);
        $this->assertNotEmpty($tx->control_reference);
        $this->assertNotEmpty($tx->file_path);

        // Verify archive file exists on storage
        Storage::disk('local')->assertExists($tx->file_path);
    }

    public function test_transmits_vermas_solas_vgm(): void
    {
        Storage::fake('local');

        $company = Company::create(['name' => 'VERMAS Carrier Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $shipment = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OEX-EDI-VGM-' . uniqid(),
            'booking_no' => 'BKG-VGM-' . rand(10000, 99999),
            'status'     => 'Confirmed',
        ]);

        $container = OceanExportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no'    => 'TGHU1122334',
            'weight_kg'       => 22400.00,
        ]);

        $response = $this->actingAs($user)->postJson("/edi/ocean-export/{$shipment->id}/vermas/transmit", [
            'container_id' => $container->id,
            'weight'       => 22400.00,
            'method'       => 'SM1',
            'protocol'     => 'SFTP',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success'      => true,
            'transmission' => [
                'message_type' => 'VERMAS',
                'status'       => 'DELIVERED',
            ],
        ]);

        $this->assertDatabaseHas('edi_transmissions', [
            'company_id'   => $company->id,
            'message_type' => 'VERMAS',
            'status'       => 'DELIVERED',
        ]);
    }

    public function test_transmits_fwb_to_airline_edi_pipeline(): void
    {
        Storage::fake('local');

        $company = Company::create(['name' => 'FWB Air Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $carrier = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'EK',
            'name'       => 'Emirates SkyCargo',
            'type'       => 'AIRLINE',
        ]);

        $depPort = Port::first();
        $dstPort = Port::latest()->first();

        $shipment = AirExport::withoutGlobalScopes()->create([
            'company_id'  => $company->id,
            'file_no'     => 'AEX-EDI-FWB-' . uniqid(),
            'mawb_no'     => '176-12345675',
            'carrier_id'  => $carrier->id,
            'flight_no'   => 'EK202',
            'flight_date' => '2026-12-05',
            'dep_port_id' => $depPort ? $depPort->id : null,
            'dst_port_id' => $dstPort ? $dstPort->id : null,
            'pieces'      => 45,
            'gross_weight'=> 1250.00,
            'status'      => 'Confirmed',
        ]);

        $response = $this->actingAs($user)->postJson("/edi/air-export/{$shipment->id}/fwb/transmit", [
            'protocol' => 'AS2',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success'      => true,
            'transmission' => [
                'company_id'   => $company->id,
                'message_type' => 'FWB',
                'carrier_scac' => 'EK',
                'status'       => 'DELIVERED',
                'ack_code'     => 'FMA',
            ],
        ]);
    }

    public function test_edi_transmissions_strictly_enforce_tenant_isolation(): void
    {
        $companyA = Company::create(['name' => 'EDI Tenant A ' . uniqid(), 'status' => 'active']);
        $companyB = Company::create(['name' => 'EDI Tenant B ' . uniqid(), 'status' => 'active']);

        $userB = User::factory()->create(['company_id' => $companyB->id]);

        $shipmentA = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $companyA->id,
            'file_no'    => 'OEX-TENANT-A-SECRET',
            'booking_no' => 'BKG-SECRET-999',
            'status'     => 'Confirmed',
        ]);

        // User B attempts to preview Company A's IFTMIN
        $previewResponse = $this->actingAs($userB)->getJson("/edi/ocean-export/{$shipmentA->id}/iftmin/preview");
        $previewResponse->assertStatus(404);

        // User B attempts to transmit Company A's IFTMIN
        $transmitResponse = $this->actingAs($userB)->postJson("/edi/ocean-export/{$shipmentA->id}/iftmin/transmit");
        $transmitResponse->assertStatus(404);
    }
}
