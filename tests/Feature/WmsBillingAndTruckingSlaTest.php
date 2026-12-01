<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\TradePartner;
use App\Models\TruckShipment;
use App\Models\WarehouseShipping;
use App\Models\Charge;
use App\Models\Invoice;
use App\Services\WarehouseStorageBillingService;
use App\Services\FuelSurchargeService;
use App\Services\TruckingDetentionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WmsBillingAndTruckingSlaTest extends TestCase
{
    protected $company;
    protected $companyB;
    protected $user;
    protected $userB;
    protected $customer;
    protected $trucker;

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
            ['subdomain' => 'wms-test-corp'],
            ['name' => 'Freight Master Global', 'email' => 'admin@freightmaster.test', 'status' => 'active']
        );

        $this->companyB = Company::firstOrCreate(
            ['subdomain' => 'competitor-corp'],
            ['name' => 'Competitor Freight Ltd', 'email' => 'admin@competitor.test', 'status' => 'active']
        );

        $this->user = User::firstOrCreate(
            ['email' => 'wms_admin@freightmaster.test'],
            [
                'name' => 'WMS Admin',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'admin',
            ]
        );

        $this->userB = User::firstOrCreate(
            ['email' => 'wms_adminB@competitor.test'],
            [
                'name' => 'Competitor Admin',
                'password' => bcrypt('password123'),
                'company_id' => $this->companyB->id,
                'role' => 'admin',
            ]
        );

        $this->customer = TradePartner::firstOrCreate(
            ['name' => 'Apex Global Importers', 'company_id' => $this->company->id],
            ['code' => 'APEX01', 'type' => 'CUSTOMER', 'currency_id' => 1]
        );

        $this->trucker = TradePartner::firstOrCreate(
            ['name' => 'Swift Intermodal Trucking', 'company_id' => $this->company->id],
            ['code' => 'SWIFT01', 'type' => 'TRUCKER', 'currency_id' => 1]
        );
    }

    /**
     * Task 5.1 Verification:
     * Receive 10 pallets on Day 1, release on Day 15 with 5 free days.
     * Assert draft AR invoice generated for 10 pallets × 10 billable days × $15/day = $1,500.00.
     * And 30 days stored with 5 free days @ $2/pallet/day = $500.00.
     */
    public function test_wms_storage_billing_service_and_api()
    {
        $service = app(WarehouseStorageBillingService::class);

        // Scenario 1: Direct Service Calculation (10 pallets, 15 days elapsed, 5 free days @ $15/day)
        $calc1 = $service->calculateStorageCharges(
            receiveDate: '2026-01-01',
            shipDate: '2026-01-15',
            palletCount: 10,
            freeDays: 5,
            dailyPalletRate: 15.00,
            inclusive: true // Jan 1 to Jan 15 inclusive = 15 elapsed days
        );

        $this->assertEquals(15, $calc1['total_elapsed_days']);
        $this->assertEquals(10, $calc1['billable_days']);
        $this->assertEquals(1500.00, $calc1['total_amount']);

        // Scenario 2: 30 days stored, 5 free days @ $2/pallet/day for 10 pallets = 10 * 25 * 2 = $500.00
        $calc2 = $service->calculateStorageCharges(
            receiveDate: '2026-01-01',
            shipDate: '2026-01-31',
            palletCount: 10,
            freeDays: 5,
            dailyPalletRate: 2.00,
            inclusive: false // 30 days difference
        );

        $this->assertEquals(30, $calc2['total_elapsed_days']);
        $this->assertEquals(25, $calc2['billable_days']);
        $this->assertEquals(500.00, $calc2['total_amount']);

        // Scenario 3: End-to-end Invoice Generation via HTTP endpoint
        $shipping = WarehouseShipping::create([
            'company_id' => $this->company->id,
            'shipping_no' => 'WH-OUT-' . uniqid(),
            'shipping_date' => '2026-01-15',
            'customer_id' => $this->customer->id,
        ]);

        $response = $this->actingAs($this->user)->postJson(route('shipping.storage-invoice', $shipping->id), [
            'receive_date' => '2026-01-01',
            'pallet_count' => 10,
            'free_days' => 5,
            'daily_pallet_rate' => 15.00,
            'inclusive' => true,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseHas('invoices', [
            'company_id' => $this->company->id,
            'type' => 'AR',
            'status' => 'DRAFT',
            'total_amount' => 1500.00,
            'invoiceable_id' => $shipping->id,
        ]);

        // Scenario 4: Multi-tenant protection - Company B cannot generate or access Company A's invoice
        $unauthResponse = $this->actingAs($this->userB)->postJson(route('shipping.storage-invoice', $shipping->id), [
            'pallet_count' => 10,
        ]);
        $unauthResponse->assertStatus(404);
    }

    /**
     * Task 5.2 Verification:
     * Quote $2,000 base haul with diesel at $4.10/gal (18.5% FSC) -> $370.00 FSC.
     * Quote $2,000 base haul with diesel at $4.20/gal (18.0% FSC) -> $360.00 FSC.
     * Database-driven weekly index matrix verified.
     */
    public function test_trucking_fuel_surcharge_calculation_and_accrual()
    {
        $service = app(FuelSurchargeService::class);

        // Benchmark 1: $4.10/gal yields 18.5% FSC ($370.00 on $2,000)
        $res1 = $service->calculateFsc(2000.00, 4.10);
        $this->assertEquals(18.50, $res1['fsc_percent']);
        $this->assertEquals(370.00, $res1['fsc_amount']);
        $this->assertEquals(2370.00, $res1['total_with_fsc']);

        // Benchmark 2: $4.20/gal yields 18.0% FSC ($360.00 on $2,000)
        $res2 = $service->calculateFsc(2000.00, 4.20);
        $this->assertEquals(18.00, $res2['fsc_percent']);
        $this->assertEquals(360.00, $res2['fsc_amount']);
        $this->assertEquals(2360.00, $res2['total_with_fsc']);

        // Benchmark 3: Database-driven DOE weekly rate lookup
        DB::table('fuel_surcharges')->insert([
            'company_id' => null,
            'effective_date' => '2026-11-15',
            'diesel_price_min' => 4.50,
            'diesel_price_max' => 4.59,
            'diesel_price_peg' => 4.55,
            'fsc_percentage' => 22.50,
            'source' => 'DOE_WEEKLY',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resDb = $service->calculateFsc(2000.00, 4.55, '2026-11-20');
        $this->assertEquals(22.50, $resDb['fsc_percent']);
        $this->assertEquals(450.00, $resDb['fsc_amount']);

        // Benchmark 4: HTTP API endpoint to apply FSC to TruckShipment
        $shipment = TruckShipment::create([
            'company_id' => $this->company->id,
            'file_no' => 'TRK-FSC-' . uniqid(),
            'customer_id' => $this->customer->id,
            'trucker_id' => $this->trucker->id,
            'bill_to_id' => $this->customer->id,
        ]);

        $response = $this->actingAs($this->user)->postJson(route('truck-shipments.apply-fsc', $shipment->id), [
            'base_haul' => 2000.00,
            'diesel_price' => 4.10,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'fsc_percent' => 18.50,
                'fsc_amount' => 370.00,
            ],
        ]);

        $this->assertDatabaseHas('charges', [
            'company_id' => $this->company->id,
            'chargeable_type' => TruckShipment::class,
            'chargeable_id' => $shipment->id,
            'type' => 'AR',
            'charge_code' => 'FSC',
            'amount' => 370.00,
        ]);

        $shipment->refresh();
        $this->assertEquals(2000.00, (float) $shipment->base_haul_rate);
        $this->assertEquals(4.10, (float) $shipment->diesel_price);
        $this->assertEquals(18.50, (float) $shipment->fsc_percentage);
        $this->assertEquals(370.00, (float) $shipment->fsc_amount);
    }

    /**
     * Task 5.3 Verification:
     * Driver waits 4.5 hours at shipper (2.5 hours billable after 2h free time).
     * Assert driver AP charge $162.50 ($65/hr) and customer AR charge $212.50 ($85/hr).
     */
    public function test_loading_dock_wait_time_detention_billing()
    {
        $service = app(TruckingDetentionService::class);

        $shipment = TruckShipment::create([
            'company_id' => $this->company->id,
            'file_no' => 'TRK-DET-' . uniqid(),
            'customer_id' => $this->customer->id,
            'trucker_id' => $this->trucker->id,
            'bill_to_id' => $this->customer->id,
        ]);

        // Scenario 1: Direct Service Call
        $arrival = '2026-11-22 08:00:00';
        $departure = '2026-11-22 12:30:00'; // 4.5 hours elapsed

        $result = $service->calculateAndAccrueDetention(
            $shipment,
            $arrival,
            $departure,
            freeHours: 2.0,
            driverApRate: 65.00,
            customerArRate: 85.00
        );

        $this->assertEquals(4.50, $result['total_wait_hours']);
        $this->assertEquals(2.0, $result['free_hours']);
        $this->assertEquals(2.50, $result['billable_hours']);
        $this->assertEquals(162.50, $result['driver_ap_amount']);
        $this->assertEquals(212.50, $result['customer_ar_amount']);

        // Verify AP charge created for driver
        $this->assertDatabaseHas('charges', [
            'company_id' => $this->company->id,
            'chargeable_type' => TruckShipment::class,
            'chargeable_id' => $shipment->id,
            'type' => 'AP',
            'charge_code' => 'DET_TRUCK',
            'amount' => 162.50,
            'vendor_id' => $this->trucker->id,
        ]);

        // Verify AR charge created for customer
        $this->assertDatabaseHas('charges', [
            'company_id' => $this->company->id,
            'chargeable_type' => TruckShipment::class,
            'chargeable_id' => $shipment->id,
            'type' => 'AR',
            'charge_code' => 'DET_TRUCK',
            'amount' => 212.50,
            'bill_to_id' => $this->customer->id,
        ]);

        // Scenario 2: HTTP API endpoint
        $shipment2 = TruckShipment::create([
            'company_id' => $this->company->id,
            'file_no' => 'TRK-DET-' . uniqid(),
            'customer_id' => $this->customer->id,
            'trucker_id' => $this->trucker->id,
            'bill_to_id' => $this->customer->id,
        ]);

        $response = $this->actingAs($this->user)->postJson(route('truck-shipments.detention', $shipment2->id), [
            'arrival_time' => '2026-11-22 09:00:00',
            'departure_time' => '2026-11-22 13:30:00', // 4.5 hours
            'free_hours' => 2.0,
            'driver_ap_rate' => 65.00,
            'customer_ar_rate' => 85.00,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'billable_hours' => 2.50,
                'driver_ap_amount' => 162.50,
                'customer_ar_amount' => 212.50,
            ],
        ]);

        // Scenario 3: Multi-tenant protection (404/403 fail-closed)
        $unauth = $this->actingAs($this->userB)->postJson(route('truck-shipments.detention', $shipment2->id), [
            'arrival_time' => '2026-11-22 09:00:00',
            'departure_time' => '2026-11-22 13:30:00',
        ]);
        $this->assertContains($unauth->status(), [403, 404]);
    }
}
