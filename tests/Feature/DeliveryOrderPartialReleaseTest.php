<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use Illuminate\Support\Facades\DB;

class DeliveryOrderPartialReleaseTest extends TestCase
{
    protected $company;
    protected $user;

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
            ['subdomain' => 'do-partial-corp'],
            ['name' => 'DO Partial Corp', 'status' => 'active', 'is_active' => true]
        );

        $this->user = User::firstOrCreate(
            ['email' => 'do_officer@test.com'],
            [
                'name' => 'DO Officer',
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
    }

    public function test_generating_delivery_order_for_3_specific_containers_out_of_5()
    {
        $unique = uniqid();
        $shipment = OceanImport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OI-SPLIT-' . $unique,
            'mbl_no' => 'MBL-SPLIT-' . $unique,
            'status' => 'Arrived',
        ]);

        $c1 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'MSKU-001-' . $unique]);
        $c2 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'MSKU-002-' . $unique]);
        $c3 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'MSKU-003-' . $unique]);
        $c4 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'MSKU-004-' . $unique, 'is_customs_hold' => true]);
        $c5 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'MSKU-005-' . $unique, 'is_customs_hold' => true]);

        // Request Delivery Order releasing only 3 specific containers (c1, c2, c3)
        $selectedIds = [$c1->id, $c2->id, $c3->id];
        $response = $this->actingAs($this->user)->getJson(
            route('ocean-import.delivery-order', ['id' => $shipment->id, 'container_ids' => implode(',', $selectedIds)])
        );

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
        $this->assertEquals('PARTIAL_RELEASE', $response->json('release_status'));
        $this->assertEquals(5, $response->json('total_containers'));
        $this->assertEquals(3, $response->json('released_count'), 'Assert exactly 3 containers are released on DO');
        $this->assertEquals(2, $response->json('held_count'), 'Assert exactly 2 containers remain held/unreleased');

        $releasedIds = collect($response->json('released_containers'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing($selectedIds, $releasedIds);

        $heldIds = collect($response->json('held_containers'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$c4->id, $c5->id], $heldIds);
        $this->assertStringContainsString('-PARTIAL', $response->json('delivery_order_no'));
    }

    public function test_customs_hold_auto_excludes_held_containers_when_no_selection_provided()
    {
        $unique = uniqid();
        $shipment = OceanImport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OI-HOLD-' . $unique,
            'mbl_no' => 'MBL-HOLD-' . $unique,
            'status' => 'Arrived',
        ]);

        $c1 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'HOLD-001-' . $unique, 'is_customs_hold' => false]);
        $c2 = OceanImportContainer::create(['company_id' => $this->company->id, 'ocean_import_id' => $shipment->id, 'container_no' => 'HOLD-002-' . $unique, 'is_customs_hold' => true]);

        $response = $this->actingAs($this->user)->getJson(
            route('ocean-import.delivery-order', ['id' => $shipment->id])
        );

        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('released_count'));
        $this->assertEquals(1, $response->json('held_count'));
        $this->assertEquals('PARTIAL_RELEASE', $response->json('release_status'));
        $this->assertEquals($c1->id, $response->json('released_containers.0.id'));
    }
}
