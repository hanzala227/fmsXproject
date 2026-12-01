<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanImport;
use App\Models\ShipmentTracking;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class TrackingMultiTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $adminCompany1;
    protected $adminCompany2;
    protected $shipmentCompany1;
    protected $shipmentCompany2;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX2.0',
            ]);
            DB::purge('sqlite');
            DB::purge('mysql');
            DB::reconnect('mysql');
        }

        $this->company1 = Company::firstOrCreate(
            ['subdomain' => 'c1tracking'],
            ['name' => 'Company One Tracking Test', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'c2tracking'],
            ['name' => 'Company Two Tracking Test', 'status' => 'active']
        );

        $this->adminCompany1 = User::firstOrCreate(
            ['email' => 'admin_c1_track@fms.com'],
            [
                'name' => 'Admin C1 Track',
                'password' => Hash::make('password123'),
                'company_id' => $this->company1->id,
                'role' => 'Admin',
                'status' => 'Enable',
            ]
        );
        $this->adminCompany1->update([
            'company_id' => $this->company1->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $this->adminCompany2 = User::firstOrCreate(
            ['email' => 'admin_c2_track@fms.com'],
            [
                'name' => 'Admin C2 Track',
                'password' => Hash::make('password123'),
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
            ]
        );
        $this->adminCompany2->update([
            'company_id' => $this->company2->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $this->shipmentCompany1 = OceanImport::firstOrCreate(
            ['file_no' => 'OI-C1-TRACK-001', 'company_id' => $this->company1->id],
            [
                'status' => 'Active',
                'created_by' => $this->adminCompany1->id,
            ]
        );

        $this->shipmentCompany2 = OceanImport::firstOrCreate(
            ['file_no' => 'OI-C2-TRACK-002', 'company_id' => $this->company2->id],
            [
                'status' => 'Active',
                'created_by' => $this->adminCompany2->id,
            ]
        );
    }

    /**
     * MT-14: Cross-tenant shipment IDOR in sync is rejected with 403 Forbidden.
     */
    public function test_sync_rejects_cross_tenant_shipment_idor(): void
    {
        $payload = [
            'tracking_number' => 'MSCU1234567',
            'type' => 'container',
            'shipment_id' => $this->shipmentCompany2->id,
            'shipment_type' => 'ocean_import',
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson(route('api.tracking.sync'), $payload);

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'message' => 'Unauthorized: Shipment belongs to another company.',
        ]);
    }

    /**
     * MT-14: Arbitrary PHP class in shipment_type is rejected with 422 Unprocessable Entity.
     */
    public function test_sync_rejects_arbitrary_shipment_type_class(): void
    {
        $payload = [
            'tracking_number' => 'MSCU1234567',
            'type' => 'container',
            'shipment_id' => $this->shipmentCompany1->id,
            'shipment_type' => 'App\Models\User',
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson(route('api.tracking.sync'), $payload);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'message' => 'Invalid shipment type specified.',
        ]);
    }

    /**
     * MT-14: Cross-tenant tracking details query is rejected with 404 (scoped out).
     */
    public function test_get_details_does_not_leak_other_tenant_shipment_tracking(): void
    {
        // Tracking record belonging strictly to Company 2
        $trackingC2 = ShipmentTracking::firstOrCreate(
            ['tracking_number' => 'C2TRACK9999999'],
            [
                'company_id' => $this->company2->id,
                'trackable_type' => OceanImport::class,
                'trackable_id' => $this->shipmentCompany2->id,
                'current_status' => 'IN_TRANSIT',
                'last_polled_at' => now(),
            ]
        );

        $response = $this->actingAs($this->adminCompany1)->getJson(route('api.tracking.details', [
            'shipment_id' => $this->shipmentCompany2->id,
            'shipment_type' => 'ocean_import',
        ]));

        $this->assertTrue(in_array($response->status(), [403, 404]), "Expected 403 or 404, got {$response->status()}");
    }

    /**
     * MT-14: Cross-tenant manual tracking event creation is blocked with 403 Forbidden.
     */
    public function test_add_manual_event_rejects_cross_tenant_tracking_tamper(): void
    {
        $trackingC2 = ShipmentTracking::firstOrCreate(
            ['tracking_number' => 'C2TAMPER1111111'],
            [
                'company_id' => $this->company2->id,
                'trackable_type' => OceanImport::class,
                'trackable_id' => $this->shipmentCompany2->id,
                'current_status' => 'IN_TRANSIT',
                'last_polled_at' => now(),
            ]
        );

        $payload = [
            'shipment_tracking_id' => $trackingC2->id,
            'title' => 'Tampered Milestone Note',
            'event_date_time' => now()->format('Y-m-d H:i:s'),
            'event_classifier' => 'ACT',
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson(route('api.tracking.manual-event'), $payload);

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'message' => 'Unauthorized: Tracking record belongs to another company.',
        ]);
    }

    /**
     * MT-14: Own company manual event creation succeeds.
     */
    public function test_own_company_manual_event_creation_succeeds(): void
    {
        $trackingC1 = ShipmentTracking::firstOrCreate(
            ['tracking_number' => 'C1VALID2222222'],
            [
                'company_id' => $this->company1->id,
                'trackable_type' => OceanImport::class,
                'trackable_id' => $this->shipmentCompany1->id,
                'current_status' => 'IN_TRANSIT',
                'last_polled_at' => now(),
            ]
        );

        $payload = [
            'shipment_tracking_id' => $trackingC1->id,
            'title' => 'Legit Milestone Note',
            'event_date_time' => now()->format('Y-m-d H:i:s'),
            'event_classifier' => 'ACT',
        ];

        $response = $this->actingAs($this->adminCompany1)->postJson(route('api.tracking.manual-event'), $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }
}
