<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\TradePartner;
use App\Models\AirExport;
use App\Models\HazmatDetail;
use App\Models\CbpFormalEntry;
use App\Services\SanctionsScreeningService;
use App\Services\CustomsEntryService;
use App\Rules\Iso3779VinRule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class RegulatoryComplianceAndHazmatTest extends TestCase
{
    protected $company;
    protected $user;
    protected $customer;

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

        $this->company = Company::firstOrCreate(
            ['subdomain' => 'regulatory-corp'],
            ['name' => 'Regulatory Compliance Corp', 'email' => 'compliance@regcorp.test', 'status' => 'active']
        );

        $this->user = User::firstOrCreate(
            ['email' => 'compliance_officer@regcorp.test'],
            [
                'name' => 'Compliance Officer',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );
        $this->user->update(['email_verified_at' => now()]);

        $this->customer = TradePartner::firstOrCreate(
            ['name' => 'Clean Tech Logistics', 'company_id' => $this->company->id],
            ['code' => 'CTL001', 'type' => 'CUSTOMER', 'currency_id' => 1]
        );
    }

    /**
     * Task 8.1 Verification:
     * Dangerous Goods (Hazmat) Full Relational Model & IATA DGD Generation.
     * Book hazardous air shipment with UN 3481, Class 9; assert IATA DGD generates compliant printable declaration.
     */
    public function test_dangerous_goods_hazmat_dgd_generation_and_print()
    {
        $shipment = AirExport::create([
            'company_id' => $this->company->id,
            'file_no' => 'AE-DGD-' . uniqid(),
            'mawb_no' => '098-12345675',
            'customer_id' => $this->customer->id,
        ]);

        // Attach Hazmat Details via API
        $response = $this->actingAs($this->user)->postJson(route('air-exports.hazmat.store', $shipment->id), [
            'un_number' => 'UN 3481',
            'class_division' => '9',
            'proper_shipping_name' => 'Lithium ion batteries packed with equipment',
            'packing_group' => 'II',
            'packing_instruction' => '966',
            'aircraft_type' => 'PASSENGER_AND_CARGO',
            'quantity_and_type_of_packing' => '10 Fibreboard Boxes x 15 kg G',
            'authorization' => 'Section II',
            'shipper_declaration_signed_by' => 'Certified DGR Specialist John Doe',
            'emergency_contact_phone' => '+1-800-424-9300 (CHEMTREC)',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'un_number' => 'UN 3481',
                'class_division' => '9',
                'packing_group' => 'II',
            ],
        ]);

        $this->assertDatabaseHas('hazmat_details', [
            'company_id' => $this->company->id,
            'hazmatable_type' => AirExport::class,
            'hazmatable_id' => $shipment->id,
            'un_number' => 'UN 3481',
            'class_division' => '9',
        ]);

        // Test DGD Printable View
        $printResponse = $this->actingAs($this->user)->get(route('air-export.dgd-print', $shipment->id));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('Declaration for Dangerous Goods');
        $printResponse->assertSee('UN 3481');
        $printResponse->assertSee('Lithium ion batteries packed with equipment');
        $printResponse->assertSee('+1-800-424-9300 (CHEMTREC)');
    }

    /**
     * Task 8.2 Verification:
     * Automated Denied Party & OFAC Sanctions Screening Hook.
     * Create trade partner with sanctioned entity name; assert system flags account and prevents booking confirmation.
     */
    public function test_automated_denied_party_screening_blocks_sanctioned_booking()
    {
        $screeningService = app(SanctionsScreeningService::class);

        // Scenario 1: Screening service accurately matches known OFAC SDN entities
        $checkSanctioned = $screeningService->screenName('Rosneft Oil Company CJSC');
        $this->assertTrue($checkSanctioned['is_sanctioned']);
        $this->assertEquals('FLAGGED', $checkSanctioned['status']);

        $checkClean = $screeningService->screenName('Acme Global Importers LLC');
        $this->assertFalse($checkClean['is_sanctioned']);
        $this->assertEquals('CLEARED', $checkClean['status']);

        // Scenario 2: Creating a trade partner with sanctioned entity name auto-flags the partner
        $sanctionedPartner = TradePartner::create([
            'company_id' => $this->company->id,
            'code' => 'SNC-' . uniqid(),
            'name' => 'Rosneft Trading Logistics Hub',
            'type' => 'CUSTOMER',
        ]);
        $screeningService->screenTradePartner($sanctionedPartner);

        $sanctionedPartner->refresh();
        $this->assertTrue((bool) $sanctionedPartner->is_sanctioned);
        $this->assertEquals('FLAGGED', $sanctionedPartner->sanctions_status);

        // Scenario 3: Attempting to create an Air Booking referencing the sanctioned partner is blocked with HTTP 422
        $bookingResponse = $this->actingAs($this->user)->post(route('air-bookings.store'), [
            'booking_no' => 'BKG-SANCT-' . uniqid(),
            'booking_date' => now()->toDateString(),
            'customer_id' => $sanctionedPartner->id,
            'status' => 'CONFIRMED',
        ]);

        $bookingResponse->assertStatus(422);
    }

    /**
     * Task 8.3 Verification:
     * Automobile Export ISO 3779 17-Character Check-Digit Validation.
     * Valid VIN passes; invalid VIN or check-digit mismatch fails with descriptive validation error.
     */
    public function test_automobile_export_iso_3779_check_digit_validation()
    {
        $rule = new Iso3779VinRule();

        // Case 1: Valid ISO 3779 VIN with valid check-digit 5
        $validVin = '1FAFP53U51A123456';
        $v1 = Validator::make(['vin' => $validVin], ['vin' => [$rule]]);
        $this->assertFalse($v1->fails(), 'Valid ISO 3779 VIN must pass validation');

        // Case 2: Prohibited letter 'I' or 'O' or 'Q'
        $invalidLetterVin = '1FAFP53UI1A123456';
        $v2 = Validator::make(['vin' => $invalidLetterVin], ['vin' => [$rule]]);
        $this->assertTrue($v2->fails());
        $this->assertStringContainsString('prohibited characters', $v2->errors()->first('vin'));

        // Case 3: Invalid length
        $shortVin = '1FAFP53U51A1234';
        $v3 = Validator::make(['vin' => $shortVin], ['vin' => [$rule]]);
        $this->assertTrue($v3->fails());
        $this->assertStringContainsString('exactly 17 characters', $v3->errors()->first('vin'));

        // Case 4: Invalid check digit mismatch (Position 9 has '7' instead of expected '5')
        $tamperedCheckDigitVin = '1FAFP53U71A123456';
        $v4 = Validator::make(['vin' => $tamperedCheckDigitVin], ['vin' => [$rule]]);
        $this->assertTrue($v4->fails());
        $this->assertStringContainsString('check-digit at position 9 is invalid', $v4->errors()->first('vin'));
    }

    /**
     * Task 8.4 Verification:
     * Customs Brokerage (CHB) Formal Entry Architecture.
     * Test HTS duty calculation on $100,000 CIF import with 3.5% duty + 0.3464% MPF.
     * Submit CBP Form 7501 and Form 3461.
     */
    public function test_customs_brokerage_duty_calculation_and_formal_entries()
    {
        $service = app(CustomsEntryService::class);

        // Verification Target: $100,000 CIF import with 3.5% duty + 0.3464% MPF
        // Duty = $3,500.00; MPF = $346.40; Total Customs Due = $3,846.40
        $calc = $service->calculateCustomsFees(
            enteredValue: 100000.00,
            dutyRatePercent: 3.50,
            isOcean: false,
            applyMpf: true
        );

        $this->assertEquals(100000.00, $calc['entered_value']);
        $this->assertEquals(3500.00, $calc['duty_amount']);
        $this->assertEquals(346.40, $calc['mpf_amount']);
        $this->assertEquals(0.00, $calc['hmf_amount']);
        $this->assertEquals(3846.40, $calc['total_customs_due']);

        // HTTP API Verification: Calculate Duty endpoint
        $calcResponse = $this->actingAs($this->user)->postJson(route('customs.calculate-duty'), [
            'entered_value' => 100000.00,
            'duty_rate_percent' => 3.50,
            'is_ocean' => false,
            'apply_mpf' => true,
        ]);

        $calcResponse->assertStatus(200);
        $calcResponse->assertJson([
            'success' => true,
            'data' => [
                'duty_amount' => 3500.00,
                'mpf_amount' => 346.40,
                'total_customs_due' => 3846.40,
            ],
        ]);

        // Submit CBP Form 7501 Entry Summary
        $res7501 = $this->actingAs($this->user)->postJson(route('customs.entry-7501'), [
            'importer_of_record_no' => '12-345678900',
            'hts_code' => '8504.40',
            'entered_value_cif' => 100000.00,
            'duty_rate_percent' => 3.50,
            'port_of_entry' => 'USLAX',
        ]);

        $res7501->assertStatus(201);
        $this->assertDatabaseHas('cbp_formal_entries', [
            'company_id' => $this->company->id,
            'form_type' => '7501',
            'entered_value_cif' => 100000.00,
            'duty_amount' => 3500.00,
            'mpf_amount' => 346.40,
            'total_customs_due' => 3846.40,
            'status' => 'SUBMITTED',
        ]);

        // Submit CBP Form 3461 Customs Release
        $res3461 = $this->actingAs($this->user)->postJson(route('customs.release-3461'), [
            'importer_of_record_no' => '12-345678900',
            'entered_value_cif' => 100000.00,
            'port_of_entry' => 'USLAX',
        ]);

        $res3461->assertStatus(201);
        $this->assertDatabaseHas('cbp_formal_entries', [
            'company_id' => $this->company->id,
            'form_type' => '3461',
            'status' => 'RELEASED',
            'ace_release_status' => '1C RELEASE PERMITTED',
        ]);
    }
}
