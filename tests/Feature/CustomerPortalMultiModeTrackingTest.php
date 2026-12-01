<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TradePartner;
use App\Models\OceanImport;
use App\Models\AirExport;
use App\Models\TruckShipment;
use Illuminate\Support\Facades\DB;

class CustomerPortalMultiModeTrackingTest extends TestCase
{
    protected $companyA;
    protected $companyB;
    protected $customerPartnerA;
    protected $customerPartnerB;
    protected $customerUserA;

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

        $this->companyA = Company::firstOrCreate(
            ['subdomain' => 'portal-mode-a'],
            ['name' => 'Company A Portal Test', 'status' => 'active', 'is_active' => true]
        );

        $this->companyB = Company::firstOrCreate(
            ['subdomain' => 'portal-mode-b'],
            ['name' => 'Company B Portal Test', 'status' => 'active', 'is_active' => true]
        );

        $this->customerPartnerA = TradePartner::firstOrCreate(
            ['company_id' => $this->companyA->id, 'name' => 'VIP Customer A Portal'],
            [
                'code' => 'VIP001',
                'type' => 'CUSTOMER',
                'status' => 'BUSINESS',
            ]
        );

        $this->customerPartnerB = TradePartner::firstOrCreate(
            ['company_id' => $this->companyB->id, 'name' => 'Other Customer B Portal'],
            [
                'code' => 'VIP002',
                'type' => 'CUSTOMER',
                'status' => 'BUSINESS',
            ]
        );

        $this->customerUserA = User::firstOrCreate(
            ['email' => 'client_portal_a@test.com'],
            [
                'name' => 'Portal User A',
                'password' => bcrypt('password123'),
                'company_id' => $this->companyA->id,
                'trade_partner_id' => $this->customerPartnerA->id,
                'role' => 'Customer',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->customerUserA->status = 'Enable';
        $this->customerUserA->role = 'Customer';
        $this->customerUserA->email_verified_at = now();
        $this->customerUserA->save();
    }

    public function test_customer_portal_shows_multi_mode_shipments()
    {
        $unique = uniqid();

        // 1. Create Ocean Import for Customer A
        $ocean = OceanImport::create([
            'company_id' => $this->companyA->id,
            'file_no' => 'OI-PORTAL-' . $unique,
            'dm_customer_id' => $this->customerPartnerA->id,
            'mbl_no' => 'MBL-OI-' . $unique,
            'status' => 'In Transit',
        ]);

        // 2. Create Air Export for Customer A
        $air = AirExport::create([
            'company_id' => $this->companyA->id,
            'file_no' => 'AE-PORTAL-' . $unique,
            'dm_customer_id' => $this->customerPartnerA->id,
            'mawb_no' => 'MAWB-AE-' . $unique,
            'flight_no' => 'EK202',
            'status' => 'Booked',
        ]);

        // 3. Create Truck Shipment for Customer A
        $truck = TruckShipment::create([
            'company_id' => $this->companyA->id,
            'file_no' => 'TK-PORTAL-' . $unique,
            'customer_id' => $this->customerPartnerA->id,
            'truck_no' => 'TRK-9900',
            'status' => 'Dispatched',
        ]);

        // 4. Create Ocean Import for Company B (Customer B)
        $oceanB = OceanImport::create([
            'company_id' => $this->companyB->id,
            'file_no' => 'OI-LEAK-' . $unique,
            'dm_customer_id' => $this->customerPartnerB->id,
            'mbl_no' => 'MBL-LEAK-' . $unique,
            'status' => 'Arrived',
        ]);

        // Login as Customer User A
        $response = $this->actingAs($this->customerUserA)->get('/portal/shipments');

        $response->assertStatus(200);
        $response->assertSee('OI-PORTAL-' . $unique);
        $response->assertSee('Ocean Import');
        $response->assertSee('AE-PORTAL-' . $unique);
        $response->assertSee('Air Export');
        $response->assertSee('TK-PORTAL-' . $unique);
        $response->assertSee('Trucking');

        // Verify Company B shipment is not leaked
        $response->assertDontSee('OI-LEAK-' . $unique);
        $response->assertDontSee('MBL-LEAK-' . $unique);

        // Test Detail View with compound ID oi-{id}
        $detailOcean = $this->actingAs($this->customerUserA)->get('/portal/shipments/oi-' . $ocean->id);
        $detailOcean->assertStatus(200);
        $detailOcean->assertSee('OI-PORTAL-' . $unique);
        $detailOcean->assertSee('MBL-OI-' . $unique);

        // Test Detail View with compound ID ae-{id}
        $detailAir = $this->actingAs($this->customerUserA)->get('/portal/shipments/ae-' . $air->id);
        $detailAir->assertStatus(200);
        $detailAir->assertSee('AE-PORTAL-' . $unique);
        $detailAir->assertSee('MAWB-AE-' . $unique);

        // Test Detail View with compound ID tk-{id}
        $detailTruck = $this->actingAs($this->customerUserA)->get('/portal/shipments/tk-' . $truck->id);
        $detailTruck->assertStatus(200);
        $detailTruck->assertSee('TK-PORTAL-' . $unique);

        // Test Fail-Closed Security: Customer A accessing Company B shipment
        $unauthorizedResp = $this->actingAs($this->customerUserA)->get('/portal/shipments/oi-' . $oceanB->id);
        $this->assertContains($unauthorizedResp->status(), [403, 404]);
    }
}
