<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\User;
use Tests\TestCase;

class ClientPortalDataIsolationTest extends TestCase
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

    public function test_client_without_trade_partner_id_never_sees_unassigned_shipments()
    {
        $company = Company::firstOrCreate(['name' => 'Demo Shipping Portal Co'], ['status' => 'active']);

        // User with role Client and NULL trade_partner_id
        $unlinkedClient = User::firstOrCreate(['email' => 'unlinked_client@example.com'], [
            'name' => 'Unlinked Client',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Client',
            'trade_partner_id' => null,
            'status' => 'Enable',
        ]);
        $unlinkedClient->trade_partner_id = null;
        $unlinkedClient->status = 'Enable';
        $unlinkedClient->save();

        // Create an unassigned draft shipment (where customer, shipper, consignee are null)
        $unassignedShipment = OceanImport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no' => 'IMP-UNASSIGNED-' . uniqid(),
            'dm_customer_id' => null,
            'dm_shipper_id' => null,
            'dm_consignee_id' => null,
            'status' => 'Active',
        ]);

        try {
            // Access client dashboard
            $response = $this->actingAs($unlinkedClient)->get(route('client.index'));
            $response->assertStatus(200);
            $response->assertViewHas('totalShipments', 0);
            $response->assertViewHas('totalInvoices', 0);

            // Access client shipments list
            $shipResponse = $this->actingAs($unlinkedClient)->get(route('client.shipments'));
            $shipResponse->assertStatus(200);
            $shipResponse->assertViewHas('oceanImports', function ($imports) {
                return $imports->count() === 0;
            });

            // Access client notifications
            $notifResponse = $this->actingAs($unlinkedClient)->get(route('client.notifications'));
            $notifResponse->assertStatus(200);
            $notifResponse->assertViewHas('totalNotifications', 0);

            // Access customer portal routes (portal/shipments, portal/dashboard)
            // Customer access middleware blocks unlinked client with 403
            $portalShipmentsRes = $this->actingAs($unlinkedClient)->get(route('customer.shipments.index'));
            $this->assertTrue(in_array($portalShipmentsRes->status(), [200, 403]));
            if ($portalShipmentsRes->status() === 200) {
                $portalShipmentsRes->assertViewHas('shipments', function ($shipments) {
                    return $shipments->count() === 0;
                });
            }

            // Customer portal show on unassigned shipment must never succeed
            $portalShowRes = $this->actingAs($unlinkedClient)->get(route('customer.shipments.show', $unassignedShipment->id));
            $this->assertTrue(in_array($portalShowRes->status(), [403, 404]));
        } finally {
            $unassignedShipment->forceDelete();
        }
    }

    public function test_customer_portal_controller_directly_guards_against_null_trade_partner_id()
    {
        $company = Company::firstOrCreate(['name' => 'Direct Portal Test Co'], ['status' => 'active']);

        $userWithoutPartner = User::firstOrCreate(['email' => 'direct_unlinked_customer@example.com'], [
            'name' => 'Direct Unlinked Customer',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Customer',
            'trade_partner_id' => null,
            'status' => 'Enable',
        ]);
        $userWithoutPartner->update(['trade_partner_id' => null, 'status' => 'Enable']);

        // Create an unassigned draft shipment
        $unassignedShipment = OceanImport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no' => 'DIR-UNASSIGNED-' . uniqid(),
            'dm_customer_id' => null,
            'dm_shipper_id' => null,
            'dm_consignee_id' => null,
            'status' => 'Active',
        ]);

        try {
            $this->actingAs($userWithoutPartner);

            // Call ShipmentTrackingController::index directly
            $controller = new \App\Http\Controllers\CustomerPortal\ShipmentTrackingController();
            $view = $controller->index(new \Illuminate\Http\Request());
            $shipments = $view->getData()['shipments'];
            $this->assertEquals(0, $shipments->count());

            // Call ShipmentTrackingController::show directly on unassigned shipment -> 404
            $threw404 = false;
            try {
                $controller->show($unassignedShipment->id);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                if ($e->getStatusCode() === 404) {
                    $threw404 = true;
                }
            }
            $this->assertTrue($threw404, 'Expected 404 when showing unassigned shipment to unlinked customer');

            // Call DashboardController::index directly
            $dashboardController = new \App\Http\Controllers\CustomerPortal\DashboardController();
            $dashView = $dashboardController->index();
            $data = $dashView->getData();
            $this->assertEquals(0, $data['oceanImports']);
            $this->assertEquals(0, $data['airExports']);
            $this->assertEquals(0, $data['totalShipments']);
            $this->assertEquals(0, $data['recentShipments']->count());
        } finally {
            $unassignedShipment->forceDelete();
        }
    }
}
