<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TradePartner;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use App\Models\Charge;
use App\Models\SystemAlert;
use App\Services\DemurrageCalculationService;
use App\Jobs\CheckContainerReturnSlaJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DemurrageAndContainerSlaTest extends TestCase
{
    protected $company;
    protected $user;
    protected $carrier;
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
            ['subdomain' => 'sla-test-corp'],
            ['name' => 'SLA Test Corporation', 'status' => 'active', 'is_active' => true]
        );

        $this->user = User::firstOrCreate(
            ['email' => 'sla_admin@test.com'],
            [
                'name' => 'SLA Admin',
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
            ['company_id' => $this->company->id, 'code' => 'SLA-LINE'],
            ['name' => 'Pacific Line Carrier', 'type' => 'CARRIER', 'status' => 'BUSINESS']
        );

        $this->customer = TradePartner::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'SLA-CUST'],
            ['name' => 'Premier Importer Corp', 'type' => 'CUSTOMER', 'status' => 'BUSINESS']
        );
    }

    public function test_auto_accrue_demurrage_generates_ap_and_ar_charges_on_shipment()
    {
        $unique = uniqid();
        $shipment = OceanImport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OI-DEM-' . $unique,
            'mbl_no' => 'MBL-DEM-' . $unique,
            'status' => 'Arrived',
            'carrier_id' => $this->carrier->id,
            'dm_customer_id' => $this->customer->id,
        ]);

        // Container with LFD 4 days ago -> exactly 4 days overdue demurrage
        $fourDaysAgo = Carbon::today()->subDays(4);
        $container = OceanImportContainer::create([
            'company_id' => $this->company->id,
            'ocean_import_id' => $shipment->id,
            'container_no' => 'MSKU1122334',
            'lfd' => $fourDaysAgo->toDateString(),
            'is_complete' => false,
        ]);

        $service = app(DemurrageCalculationService::class);
        $result = $service->autoAccrueCharges($container, 15.0); // 15% markup

        $this->assertEquals(4, $result['status']['demurrage_days']);
        $this->assertEquals(700.00, (float) $result['status']['demurrage_amount']); // 4d * $175

        // Verify AP Accrual line (Payable to Ocean Line)
        $apCharge = $result['ap_charge'];
        $this->assertNotNull($apCharge);
        $this->assertEquals('AP', $apCharge->type);
        $this->assertEquals('DEM', $apCharge->charge_code);
        $this->assertEquals(700.00, (float) $apCharge->amount);
        $this->assertEquals(4, $apCharge->qty);
        $this->assertEquals(175.00, (float) $apCharge->rate);
        $this->assertEquals($this->carrier->id, $apCharge->vendor_id);

        // Verify AR Billable line (Receivable from Customer with 15% markup: $700 * 1.15 = $805)
        $arCharge = $result['ar_charge'];
        $this->assertNotNull($arCharge);
        $this->assertEquals('AR', $arCharge->type);
        $this->assertEquals('DEM', $arCharge->charge_code);
        $this->assertEquals(805.00, (float) $arCharge->amount);
        $this->assertEquals(4, $arCharge->qty);
        $this->assertEquals(201.25, (float) $arCharge->rate); // 805 / 4
        $this->assertEquals($this->customer->id, $arCharge->bill_to_id);

        // Assert both charges are persisted and attached to the shipment
        $shipmentCharges = Charge::where('chargeable_type', OceanImport::class)
            ->where('chargeable_id', $shipment->id)
            ->get();

        $this->assertCount(2, $shipmentCharges);
        $this->assertTrue($shipmentCharges->contains('type', 'AP'));
        $this->assertTrue($shipmentCharges->contains('type', 'AR'));
    }

    public function test_container_return_sla_job_creates_high_priority_system_alert_within_48_hours()
    {
        $unique = uniqid();
        $shipment = OceanImport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OI-SLA-' . $unique,
            'mbl_no' => 'MBL-SLA-' . $unique,
            'status' => 'Delivered',
        ]);

        // Container with empty return deadline in 24 hours
        $deadline = Carbon::now()->addHours(24);
        $container = OceanImportContainer::create([
            'company_id' => $this->company->id,
            'ocean_import_id' => $shipment->id,
            'container_no' => 'SLAU5544332',
            'empty_return_deadline' => $deadline,
            'is_complete' => false,
        ]);

        // Run SLA check job
        $job = new CheckContainerReturnSlaJob($this->company->id, 48);
        $created = $job->handle();

        $this->assertGreaterThanOrEqual(1, $created);

        // Assert high priority alert was generated in system_alerts table
        $alert = SystemAlert::where('company_id', $this->company->id)
            ->where('type', 'CONTAINER_RETURN_SLA')
            ->where('source_type', OceanImportContainer::class)
            ->where('source_id', $container->id)
            ->first();

        $this->assertNotNull($alert, 'System alert must be generated for approaching empty return deadline!');
        $this->assertEquals('CRITICAL', $alert->severity);
        $this->assertStringContainsString('SLAU5544332', $alert->title);
        $this->assertFalse((bool) $alert->is_resolved);

        // Assert re-running job does not duplicate active alerts
        $secondRunCreated = $job->handle();
        $this->assertEquals(0, $secondRunCreated);
    }

    public function test_completed_container_does_not_trigger_sla_alert()
    {
        $unique = uniqid();
        $shipment = OceanImport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OI-DONE-' . $unique,
            'mbl_no' => 'MBL-DONE-' . $unique,
            'status' => 'Completed',
        ]);

        // Container with empty return deadline in 12 hours, but already returned (is_complete = true)
        OceanImportContainer::create([
            'company_id' => $this->company->id,
            'ocean_import_id' => $shipment->id,
            'container_no' => 'DONE9988776',
            'empty_return_deadline' => Carbon::now()->addHours(12),
            'empty_ret_date' => Carbon::now()->subHours(2)->toDateString(),
            'is_complete' => true,
        ]);

        $job = new CheckContainerReturnSlaJob($this->company->id, 48);
        $created = $job->handle();

        $alert = SystemAlert::where('company_id', $this->company->id)
            ->where('title', 'like', '%DONE9988776%')
            ->first();

        $this->assertNull($alert, 'Completed container must not generate empty return SLA alert.');
    }
}
