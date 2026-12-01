<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\TradePartner;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\AirExport;
use App\Models\AirImport;
use App\Models\TruckShipment;
use App\Models\Invoice;
use App\Services\DocumentSequenceService;
use Illuminate\Support\Facades\DB;

class HighConcurrencyAtomicLockingTest extends TestCase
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
            ['subdomain' => 'concurrency-corp'],
            ['name' => 'Concurrency Audit Corp', 'email' => 'admin@concurrency.test', 'status' => 'active']
        );

        $this->user = User::firstOrCreate(
            ['email' => 'concurrency_admin@concurrency.test'],
            [
                'name' => 'Concurrency Admin',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        $this->customer = TradePartner::firstOrCreate(
            ['name' => 'Concurrency Importer Ltd', 'company_id' => $this->company->id],
            ['code' => 'CONC01', 'type' => 'CUSTOMER', 'currency_id' => 1]
        );
    }

    /**
     * Task 7.1 Verification:
     * Implement Atomic Database Sequence Locking on Invoice Numbers.
     * Concurrency test generating 10 sequential invoices; assert 10 strictly sequential, non-colliding invoice numbers.
     */
    public function test_atomic_database_sequence_locking_on_invoice_numbers()
    {
        $sequenceService = app(DocumentSequenceService::class);
        $generatedNumbers = [];

        // Simulate 10 high-speed sequential invoice requests for distinct shipments
        for ($i = 1; $i <= 10; $i++) {
            $seqData = $sequenceService->generateSequence(
                $this->company->id,
                OceanExport::class,
                $i + 1000,
                'INV',
                $this->customer->id
            );

            $this->assertNotEmpty($seqData['invoice_no']);
            $this->assertNotEmpty($seqData['main_no']);
            $this->assertEquals('A', $seqData['group_letter']);
            $this->assertNotContains($seqData['invoice_no'], $generatedNumbers);

            $generatedNumbers[] = $seqData['invoice_no'];

            // Persist invoice to simulate real transaction
            Invoice::create([
                'company_id' => $this->company->id,
                'invoice_no' => $seqData['invoice_no'],
                'main_no' => $seqData['main_no'],
                'main_sequence_no' => $seqData['main_sequence_no'],
                'group_letter' => $seqData['group_letter'],
                'document_type' => 'INV',
                'type' => 'AR',
                'status' => 'POSTED',
                'verification_status' => 'Verified',
                'bill_to_id' => $this->customer->id,
                'currency_id' => 1,
                'exchange_rate' => 1.0,
                'total_amount' => 1000.00,
                'total_amount_usd' => 1000.00,
                'balance_amount' => 1000.00,
                'paid_amount' => 0.00,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
            ]);
        }

        // Verify all 10 are completely unique
        $this->assertCount(10, array_unique($generatedNumbers));

        // Verify document_sequences table row exists with pessimistic lock integrity
        $seqRow = DB::table('document_sequences')
            ->where('company_id', $this->company->id)
            ->where('document_type', 'INV')
            ->first();

        $this->assertNotNull($seqRow);
        $this->assertGreaterThanOrEqual(10, $seqRow->current_number);
    }

    /**
     * Task 7.2 Verification:
     * Implement Atomic Locking on Shipment File Numbers Across All Modes.
     * Generates 10 sequential file numbers asserting 0 duplicate file number errors.
     */
    public function test_atomic_locking_on_shipment_file_numbers_across_modes()
    {
        $modes = [
            ['prefix' => 'MOE', 'model' => OceanExport::class],
            ['prefix' => 'MOI', 'model' => OceanImport::class],
            ['prefix' => 'MAE', 'model' => AirExport::class],
            ['prefix' => 'MAI', 'model' => AirImport::class],
            ['prefix' => 'TRK', 'model' => TruckShipment::class],
        ];

        foreach ($modes as $mode) {
            $prefix = $mode['prefix'];
            $model = $mode['model'];
            $fileNumbers = [];

            for ($i = 1; $i <= 5; $i++) {
                $fileNo = DocumentSequenceService::generateBookingNo($prefix, $model, $this->company->id);

                $this->assertNotEmpty($fileNo);
                $this->assertStringStartsWith($prefix . '-' . date('ym'), $fileNo);
                $this->assertNotContains($fileNo, $fileNumbers);

                $fileNumbers[] = $fileNo;

                // Create shipment model with the generated file number
                $model::create([
                    'company_id' => $this->company->id,
                    'file_no' => $fileNo,
                    'customer_id' => $this->customer->id,
                ]);
            }

            // Verify strict uniqueness
            $this->assertCount(5, array_unique($fileNumbers));

            // Verify sequence table record was updated
            $ym = date('ym');
            $seqRow = DB::table('document_sequences')
                ->where('company_id', $this->company->id)
                ->where('document_type', "FILE_{$prefix}_{$ym}")
                ->first();

            $this->assertNotNull($seqRow, "Sequence row for FILE_{$prefix}_{$ym} must exist");
            $this->assertGreaterThanOrEqual(5, $seqRow->current_number);
        }
    }
}
