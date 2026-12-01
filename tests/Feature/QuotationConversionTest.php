<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Quotation;
use App\Models\OceanBooking;
use App\Models\AirBooking;
use App\Models\OceanExport;
use App\Models\AirExport;
use App\Models\TradePartner;
use App\Models\Port;
use App\Models\Currency;
use App\Models\Charge;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

class QuotationConversionTest extends TestCase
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

    public function test_converts_ocean_quotation_to_ocean_booking_and_clones_charges(): void
    {
        $company = Company::create(['name' => 'Ocean Quote Conversion Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $pol = Port::first();
        $pod = Port::latest()->first();
        $currency = Currency::first() ?? Currency::create(['code' => 'USD', 'name' => 'US Dollar']);

        $customer = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'SHP-QC-01',
            'name'       => 'Global Solar Tech Importers',
            'type'       => 'client',
        ]);

        $carrier = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'LINE-MSK-01',
            'name'       => 'Maersk Sealand Line',
            'type'       => 'carrier',
        ]);

        $quote = Quotation::create([
            'company_id'     => $company->id,
            'quote_no'       => 'QT-OE-2026-0001',
            'transport_mode' => 'Ocean Export',
            'shipping_type'  => 'FCL',
            'customer_id'    => $customer->id,
            'carrier_id'     => $carrier->id,
            'pol_id'         => $pol->id,
            'pod_id'         => $pod->id,
            'commodity'      => 'Solar Inverters & Panels',
            'pkg_qty'        => 400,
            'weight_kg'      => 12500.00,
            'volume_cbm'     => 45.00,
            'status'         => 'Won',
        ]);

        // Add 2 charges to the quote
        Charge::create([
            'company_id'      => $company->id,
            'chargeable_type' => Quotation::class,
            'chargeable_id'   => $quote->id,
            'type'            => 'AR',
            'charge_code'     => 'OFR',
            'charge_name'     => 'Ocean Freight Base',
            'rate'            => 2400.00,
            'qty'             => 1,
            'amount'          => 2400.00,
            'currency_id'     => $currency->id,
        ]);

        Charge::create([
            'company_id'      => $company->id,
            'chargeable_type' => Quotation::class,
            'chargeable_id'   => $quote->id,
            'type'            => 'AR',
            'charge_code'     => 'THC',
            'charge_name'     => 'Terminal Handling Charge',
            'rate'            => 350.00,
            'qty'             => 1,
            'amount'          => 350.00,
            'currency_id'     => $currency->id,
        ]);

        $response = $this->actingAs($user)->postJson("/quotations/{$quote->id}/convert-to-booking");

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertTrue($data['success']);
        $this->assertEquals('ocean', $data['booking_type']);
        $this->assertNotEmpty($data['booking_no']);

        // Check DB booking creation
        $booking = OceanBooking::where('booking_no', $data['booking_no'])->first();
        $this->assertNotNull($booking);
        $this->assertEquals($company->id, $booking->company_id);
        $this->assertEquals($customer->id, $booking->customer_id);
        $this->assertEquals($carrier->id, $booking->carrier_id);
        $this->assertEquals($pol->id, $booking->pol_id);
        $this->assertEquals($pod->id, $booking->pod_id);
        $this->assertEquals('QT-OE-2026-0001', $booking->quotation_no);

        // Check cloned charges
        $this->assertCount(2, $booking->charges);
        $this->assertEquals('OFR', $booking->charges->first()->charge_code);

        // Check quotation updated
        $quote->refresh();
        $this->assertEquals('Converted', $quote->status);
        $this->assertEquals($booking->booking_no, $quote->booking_no);
    }

    public function test_converts_air_quotation_to_air_booking_with_tact_chargeable_weight(): void
    {
        $company = Company::create(['name' => 'Air Quote Conversion Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $pol = Port::first();
        $pod = Port::latest()->first();

        $customer = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'AIR-CUST-01',
            'name'       => 'Express Pharma Logistics',
            'type'       => 'client',
        ]);

        // 100 kg, 3 CBM -> volumetric = 3 * 166.67 = 500.5 kg -> chargeable weight clamped to 500.5 kg
        $quote = Quotation::create([
            'company_id'     => $company->id,
            'quote_no'       => 'QT-AE-2026-0002',
            'transport_mode' => 'Air Export',
            'shipping_type'  => 'CONSOL',
            'customer_id'    => $customer->id,
            'pol_id'         => $pol->id,
            'pod_id'         => $pod->id,
            'commodity'      => 'Vaccines & Cold Chain Medicines',
            'pkg_qty'        => 50,
            'weight_kg'      => 100.00,
            'volume_cbm'     => 3.00,
            'status'         => 'Pending',
        ]);

        $response = $this->actingAs($user)->postJson("/quotations/{$quote->id}/convert-to-booking");

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertTrue($data['success']);
        $this->assertEquals('air', $data['booking_type']);

        $airBooking = AirBooking::where('booking_no', $data['booking_no'])->first();
        $this->assertNotNull($airBooking);
        $this->assertEquals($customer->id, $airBooking->customer_id);
        $this->assertEquals(100.00, $airBooking->gross_weight);
        $this->assertEquals(500.00, $airBooking->chargeable_weight, 'IATA TACT 1:6 rule must clamp chargeable weight');

        $quote->refresh();
        $this->assertEquals('Converted', $quote->status);
        $this->assertEquals($airBooking->booking_no, $quote->booking_no);
    }

    public function test_converts_quotation_directly_to_shipment(): void
    {
        $company = Company::create(['name' => 'Direct Shipment Conversion Co']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'role'       => 'operator',
        ]);

        $pol = Port::first();
        $pod = Port::latest()->first();

        $customer = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'DIR-SHP-01',
            'name'       => 'Direct Manufacturing Corp',
            'type'       => 'client',
        ]);

        $quote = Quotation::create([
            'company_id'     => $company->id,
            'quote_no'       => 'QT-DIR-2026-0003',
            'transport_mode' => 'Ocean Export',
            'shipping_type'  => 'FCL',
            'customer_id'    => $customer->id,
            'pol_id'         => $pol->id,
            'pod_id'         => $pod->id,
            'commodity'      => 'Industrial Steel Tubing',
            'status'         => 'Won',
        ]);

        $response = $this->actingAs($user)->postJson("/quotations/{$quote->id}/convert-to-shipment");

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertTrue($data['success']);
        $this->assertEquals('ocean', $data['shipment_type']);

        $export = OceanExport::where('file_no', $data['file_no'])->first();
        $this->assertNotNull($export);
        $this->assertEquals('QT-DIR-2026-0003', $export->quotation_no);
        $this->assertEquals($customer->id, $export->dm_customer_id);

        $quote->refresh();
        $this->assertEquals('Converted', $quote->status);
        $this->assertEquals($export->file_no, $quote->booking_no);
    }

    public function test_cross_tenant_quotation_conversion_is_blocked(): void
    {
        $companyA = Company::create(['name' => 'Company A Quotes']);
        $companyB = Company::create(['name' => 'Company B Quotes']);

        $userB = User::factory()->create([
            'company_id' => $companyB->id,
            'role'       => 'operator',
        ]);

        $quoteA = Quotation::create([
            'company_id'     => $companyA->id,
            'quote_no'       => 'QT-CO-A-0001',
            'transport_mode' => 'Ocean Export',
            'status'         => 'Won',
        ]);

        // User from Company B attempts to convert Company A's quote
        $response = $this->actingAs($userB)->postJson("/quotations/{$quoteA->id}/convert-to-booking");

        $this->assertTrue(in_array($response->getStatusCode(), [403, 404]));
    }
}
