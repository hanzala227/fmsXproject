<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TradePartner;
use App\Models\OceanExport;
use App\Models\Charge;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class CarrierReconciliationTest extends TestCase
{
    protected $company;
    protected $user;
    protected $carrier;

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
            ['subdomain' => 'carrier-recon-corp'],
            ['name' => 'Carrier Recon Corporation', 'status' => 'active', 'is_active' => true]
        );

        $this->user = User::firstOrCreate(
            ['email' => 'recon_auditor@test.com'],
            [
                'name' => 'Recon Auditor',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->user->company_id = $this->company->id;
        $this->user->status = 'Enable';
        $this->user->save();

        $this->carrier = TradePartner::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'MAEU'],
            [
                'name' => 'Maersk Line A/S',
                'type' => 'CARRIER',
                'status' => 'BUSINESS',
            ]
        );
    }

    public function test_carrier_ap_3_way_reconciliation_with_5_bls_matches_4_and_flags_1_discrepancy()
    {
        $unique = uniqid();
        $bl1 = 'MSKU-REC1-' . $unique;
        $bl2 = 'MSKU-REC2-' . $unique;
        $bl3 = 'MSKU-REC3-' . $unique;
        $bl4 = 'MSKU-REC4-' . $unique;
        $bl5 = 'MSKU-REC5-' . $unique;

        // Create 5 shipments and their AP accruals in the system
        $shipments = [
            [$bl1, 1000.00],
            [$bl2, 800.00],
            [$bl3, 1500.00],
            [$bl4, 650.00],
            [$bl5, 1000.00], // Internal accrual is $1000, carrier will bill $1250 ($250 discrepancy)
        ];

        foreach ($shipments as [$blNo, $accrualAmt]) {
            $oe = OceanExport::create([
                'company_id' => $this->company->id,
                'file_no' => 'OE-' . $blNo,
                'mbl_no' => $blNo,
                'status' => 'In Progress',
            ]);

            Charge::create([
                'company_id' => $this->company->id,
                'chargeable_type' => OceanExport::class,
                'chargeable_id' => $oe->id,
                'mbl_no' => $blNo,
                'type' => 'AP',
                'charge_code' => 'OF',
                'charge_name' => 'Ocean Freight',
                'vendor_id' => $this->carrier->id,
                'amount' => $accrualAmt,
                'total_amount' => $accrualAmt,
                'rate' => $accrualAmt,
                'qty' => 1,
                'currency_id' => 1,
            ]);
        }

        // Upload carrier statement CSV where 4 match cleanly and BL 5 is billed at $1250 ($250 variance)
        $csvContent = "bl_no,charge_name,amount,currency,carrier_invoice_no\n"
            . "{$bl1},Ocean Freight,1000.00,USD,MSK-INV-001\n"
            . "{$bl2},Ocean Freight,800.00,USD,MSK-INV-002\n"
            . "{$bl3},Ocean Freight,1500.00,USD,MSK-INV-003\n"
            . "{$bl4},Ocean Freight,650.00,USD,MSK-INV-004\n"
            . "{$bl5},Ocean Freight,1250.00,USD,MSK-INV-005\n";

        $file = UploadedFile::fake()->createWithContent('maersk_statement.csv', $csvContent);

        $response = $this->actingAs($this->user)->postJson(route('accounting.carrier-recon.reconcile'), [
            'carrier_name' => 'Maersk Line A/S',
            'statement_file' => $file,
        ]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $summary = $response->json('summary');
        $this->assertEquals(5, $summary['total_rows']);
        $this->assertEquals(4, $summary['matched_count'], 'Assert exactly 4 BLs matched cleanly');
        $this->assertEquals(1, $summary['discrepancy_count'], 'Assert exactly 1 BL flagged with rate discrepancy');
        $this->assertEquals(0, $summary['missing_ref_count']);

        $results = collect($response->json('results'));

        // Verify the 4 clean matches
        $matchedRows = $results->where('status', 'MATCHED');
        $this->assertCount(4, $matchedRows);
        foreach ($matchedRows as $mRow) {
            $this->assertEquals(0.00, (float) $mRow['variance']);
        }

        // Verify the 1 rate discrepancy of $250.00
        $discrepancyRow = $results->firstWhere('bl_no', $bl5);
        $this->assertNotNull($discrepancyRow);
        $this->assertEquals('RATE_DISCREPANCY', $discrepancyRow['status']);
        $this->assertEquals(1250.00, (float) $discrepancyRow['billed_amount']);
        $this->assertEquals(1000.00, (float) $discrepancyRow['accrued_amount']);
        $this->assertEquals(250.00, (float) $discrepancyRow['variance'], 'Assert rate discrepancy variance is exactly $250.00');
    }

    public function test_carrier_recon_flags_missing_reference_and_unaccrued_demurrage()
    {
        $unique = uniqid();
        $existingBl = 'MSKU-EXIST-' . $unique;
        $unaccruedBl = 'MSKU-UNACCRUED-' . $unique;
        $missingBl = 'MSKU-MISSING-' . $unique;

        // Existing shipment with normal freight
        $oe = OceanExport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OE-' . $existingBl,
            'mbl_no' => $existingBl,
            'status' => 'In Progress',
        ]);
        Charge::create([
            'company_id' => $this->company->id,
            'chargeable_type' => OceanExport::class,
            'chargeable_id' => $oe->id,
            'mbl_no' => $existingBl,
            'type' => 'AP',
            'charge_code' => 'OF',
            'charge_name' => 'Ocean Freight',
            'amount' => 500.00,
            'total_amount' => 500.00,
            'rate' => 500.00,
            'qty' => 1,
            'currency_id' => 1,
        ]);

        // Shipment with no charges at all
        OceanExport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OE-' . $unaccruedBl,
            'mbl_no' => $unaccruedBl,
            'status' => 'In Progress',
        ]);

        $payload = [
            'carrier_name' => 'Maersk Line A/S',
            'rows' => [
                [
                    'bl_no' => $existingBl,
                    'charge_name' => 'Ocean Freight',
                    'amount' => 500.00,
                    'currency' => 'USD',
                ],
                [
                    'bl_no' => $unaccruedBl,
                    'charge_name' => 'Port Demurrage Fee',
                    'amount' => 450.00,
                    'currency' => 'USD',
                ],
                [
                    'bl_no' => $missingBl,
                    'charge_name' => 'Ocean Freight',
                    'amount' => 800.00,
                    'currency' => 'USD',
                ],
            ]
        ];

        $response = $this->actingAs($this->user)->postJson(route('accounting.carrier-recon.reconcile'), $payload);

        $response->assertStatus(200);
        $summary = $response->json('summary');
        $this->assertEquals(1, $summary['matched_count']);
        $this->assertEquals(1, $summary['unaccrued_count']);
        $this->assertEquals(1, $summary['missing_ref_count']);

        $results = collect($response->json('results'));
        $this->assertEquals('UNACCRUED_DEMURRAGE', $results->firstWhere('bl_no', $unaccruedBl)['status']);
        $this->assertEquals('MISSING_REFERENCE', $results->firstWhere('bl_no', $missingBl)['status']);
    }

    public function test_carrier_recon_dashboard_renders()
    {
        $response = $this->actingAs($this->user)->get(route('accounting.carrier-recon.index'));
        $response->assertStatus(200);
        $response->assertSee('Carrier AP 3-Way Reconciliation Engine');
    }
}
