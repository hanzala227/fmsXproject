<?php

namespace Tests\Unit\Edi;

use App\Models\AirExport;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Models\Port;
use App\Models\TradePartner;
use App\Models\User;
use App\Models\Vessel;
use App\Services\Edi\Air\CargoImpGenerator;
use App\Services\Edi\Core\EdiMessage;
use App\Services\Edi\Core\EdiSegment;
use App\Services\Edi\Ocean\IftminGenerator;
use App\Services\Edi\Ocean\VermasGenerator;
use Tests\TestCase;

class IftminAndVermasTest extends TestCase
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
     * Test 1: EdiSegment escaping and delimiter formatting.
     */
    public function test_edi_segment_escaping_and_syntax()
    {
        $seg = new EdiSegment('LOC', [
            '9',
            ['USNYC', '139', '6', "NEW YORK? PORT+TERMINAL 'A'"]
        ]);

        $rendered = $seg->render(false);

        // '?' should be '??', '+' should be '?+', "'" should be "?'"
        $this->assertStringStartsWith('LOC+9+USNYC:139:6:NEW YORK?? PORT?+TERMINAL ?\'A?\'', $rendered);
        $this->assertStringEndsWith("'", $rendered);
    }

    /**
     * Test 2: EdiMessage envelope and segment counter integrity.
     */
    public function test_edi_message_envelope_and_segment_count()
    {
        $msg = new EdiMessage('SENDER', 'RECEIVER', 'IFTMIN', 'D', '96A', 'REF12345');
        $msg->addSegmentRaw('BGM', [['340', '', ''], 'BK100', '9']);
        $msg->addSegmentRaw('DTM', [['137', '20261120', '102']]);
        $msg->addSegmentRaw('LOC', ['9', ['USNYC', '139', '6']]);

        $compiled = $msg->compile(true);

        $this->assertStringContainsString('UNB+UNOA:2+SENDER:ZZZ+RECEIVER:ZZZ+', $compiled);
        $this->assertStringContainsString('UNH+REF12345+IFTMIN:D:96A:UN\'', $compiled);
        $this->assertStringContainsString('BGM+340+BK100+9\'', $compiled);
        $this->assertStringContainsString('DTM+137:20261120:102\'', $compiled);
        $this->assertStringContainsString('LOC+9+USNYC:139:6\'', $compiled);

        // UNH (1) + BGM (1) + DTM (1) + LOC (1) + UNT (1) = 5 segments
        $this->assertStringContainsString("UNT+5+REF12345'", $compiled);
        $this->assertStringContainsString("UNZ+1+REF12345'", $compiled);
    }

    /**
     * Test 3: Ocean Shipping Instructions (IFTMIN) generated from real OceanExport.
     */
    public function test_iftmin_shipping_instructions_generator()
    {
        $company = Company::firstOrCreate(['name' => 'Apex Global Logistics'], ['status' => 'active']);
        $shipper = TradePartner::firstOrCreate(['name' => 'Alpha Exporters Inc.'], ['code' => 'EXP-ALPHA', 'type' => 'SHIPPER', 'company_id' => $company->id]);
        $consignee = TradePartner::firstOrCreate(['name' => 'Omega Importers GmbH'], ['code' => 'IMP-OMEGA', 'type' => 'CONSIGNEE', 'company_id' => $company->id]);
        $pol = Port::firstOrCreate(['code' => 'USNYC'], ['name' => 'Port of New York', 'country_id' => 1]);
        $pod = Port::firstOrCreate(['code' => 'DEHAM'], ['name' => 'Port of Hamburg', 'country_id' => 1]);
        $vessel = Vessel::firstOrCreate(['name' => 'EVER GIVEN'], []);

        $uniqueId = uniqid();
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-' . $uniqueId,
            'booking_no' => 'MSK-BK-88229',
            'mbl_no'     => 'MSCU9876543',
            'dm_shipper_id' => $shipper->id,
            'dm_consignee_id' => $consignee->id,
            'pol_id'     => $pol->id,
            'pod_id'     => $pod->id,
            'vessel_id'  => $vessel->id,
            'voyage'     => '120E',
            'description'=> 'ELECTRONIC CONSUMER GOODS - TABLETS',
            'mark'       => 'APEX/HAMBURG/1-50',
            'etd'        => '2026-12-01',
            'eta'        => '2026-12-15',
        ]);

        $container = OceanExportContainer::withoutTenant()->create([
            'company_id' => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no' => 'MSCU3054383',
            'seal_no'      => 'SL-994412',
            'weight_kg'    => 24500.0,
            'measure_cbm'  => 55.4,
            'pkg_qty'      => 450,
        ]);

        try {
            $generator = IftminGenerator::forShipment($shipment);
            $ediMessage = $generator->generate();
            $compiled = $ediMessage->compile(true);

            $this->assertStringContainsString('IFTMIN:D:96A:UN', $compiled);
            $this->assertStringContainsString('BGM+340+MSK-BK-88229+9\'', $compiled);
            $this->assertStringContainsString('RFF+BN:MSK-BK-88229\'', $compiled);
            $this->assertStringContainsString('RFF+BM:MSCU9876543\'', $compiled);
            $this->assertStringContainsString('EVER GIVEN', $compiled);
            $this->assertStringContainsString('LOC+9+USNYC', $compiled);
            $this->assertStringContainsString('LOC+11+DEHAM', $compiled);
            $this->assertStringContainsString('NAD+CZ+', $compiled);
            $this->assertStringContainsString('Alpha Exporters Inc.', $compiled);
            $this->assertStringContainsString('NAD+CN+', $compiled);
            $this->assertStringContainsString('Omega Importers GmbH', $compiled);
            $this->assertStringContainsString('EQD+CN+MSCU3054383', $compiled);
            $this->assertStringContainsString('MEA+AAE+G+KGM:24500', $compiled);
            $this->assertStringContainsString('SEL+SL-994412+SH\'', $compiled);
        } finally {
            $container->forceDelete();
            $shipment->forceDelete();
        }
    }

    /**
     * Test 4: SOLAS VGM (VERMAS) Generator for certified container weight.
     */
    public function test_vermas_solas_vgm_generator()
    {
        $company = Company::firstOrCreate(['name' => 'Apex Global Logistics'], ['status' => 'active']);
        $uniqueId = uniqid();
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-VGM-' . $uniqueId,
            'booking_no' => 'BK-VGM-991',
        ]);

        $container = OceanExportContainer::withoutTenant()->create([
            'company_id' => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no' => 'CMAU1234567',
            'weight_kg'    => 28350.0,
        ]);

        try {
            $vermas = VermasGenerator::forContainer($shipment, $container, 28350.0, 'SM1', 'Captain Smith')->generate();
            $compiled = $vermas->compile(true);

            $this->assertStringContainsString('VERMAS:D:16A:UN', $compiled);
            $this->assertStringContainsString('BGM+7+VGM-CMAU1234567-', $compiled);
            $this->assertStringContainsString('EQD+CN+CMAU1234567', $compiled);
            $this->assertStringContainsString('MEA+AAE+VGM+KGM:28350', $compiled);
            $this->assertStringContainsString('DOC+SM1\'', $compiled);
            $this->assertStringContainsString('Captain Smith', $compiled);
        } finally {
            $container->forceDelete();
            $shipment->forceDelete();
        }
    }

    /**
     * Test 5: Air Freight IATA Cargo-IMP (FWB/16 and FHL/4).
     */
    public function test_iata_cargo_imp_fwb_and_fhl_generator()
    {
        $company = Company::firstOrCreate(['name' => 'Apex Global Logistics'], ['status' => 'active']);
        $dep = Port::firstOrCreate(['code' => 'LHR'], ['name' => 'London Heathrow', 'country_id' => 1]);
        $dst = Port::firstOrCreate(['code' => 'JFK'], ['name' => 'New York JFK', 'country_id' => 1]);

        $uniqueId = uniqid();
        $air = AirExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'AE-' . $uniqueId,
            'mawb_no'    => '176-12345675',
            'flight_no'  => 'EK201',
            'dep_port_id'=> $dep->id,
            'dst_port_id'=> $dst->id,
            'pkg_qty'    => 12,
            'gross_weight' => 1450.5,
            'volume'     => 4.2,
            'selling_rate' => 3.75,
            'label_description' => 'AUTO SPARE PARTS',
        ]);

        try {
            $gen = CargoImpGenerator::forShipment($air);
            $fwb = $gen->generateFwb();
            $fhl = $gen->generateFhl();

            // FWB assertions
            $this->assertStringStartsWith('FWB/16', $fwb);
            $this->assertStringContainsString('176-12345675LHRJFK/T12K1450.5MC4.20', $fwb);
            $this->assertStringContainsString('FLT/EK201/', $fwb);
            $this->assertStringContainsString('SHP', $fwb);
            $this->assertStringContainsString('CNE', $fwb);
            $this->assertStringContainsString('AUTO SPARE PARTS', $fwb);

            // FHL assertions
            $this->assertStringStartsWith('FHL/4', $fhl);
            $this->assertStringContainsString('MBI/176-12345675LHRJFK/T12K1450.5', $fhl);
            $this->assertStringContainsString('HBS/', $fhl);
        } finally {
            $air->forceDelete();
        }
    }
}
