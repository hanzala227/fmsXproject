<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TodoTask;
use App\Models\Lead;
use App\Models\WarehouseInventoryItem;
use App\Models\OceanImport;
use App\Models\TradePartner;
use Illuminate\Support\Facades\DB;

class TenantScopingPhase1Test extends TestCase
{
    protected $companyA;
    protected $companyB;
    protected $userA;
    protected $userB;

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
            ['subdomain' => 'tenant-scope-a'],
            ['name' => 'Tenant A Logistics', 'status' => 'active', 'is_active' => true]
        );

        $this->companyB = Company::firstOrCreate(
            ['subdomain' => 'tenant-scope-b'],
            ['name' => 'Tenant B Freight', 'status' => 'active', 'is_active' => true]
        );

        $this->userA = User::firstOrCreate(
            ['email' => 'operator_a_scope@test.com'],
            [
                'name' => 'Operator A Scope',
                'password' => bcrypt('secret123'),
                'role' => 'Operator',
                'company_id' => $this->companyA->id,
                'status' => 'Enable',
            ]
        );

        $this->userB = User::firstOrCreate(
            ['email' => 'operator_b_scope@test.com'],
            [
                'name' => 'Operator B Scope',
                'password' => bcrypt('secret123'),
                'role' => 'Operator',
                'company_id' => $this->companyB->id,
                'status' => 'Enable',
            ]
        );
    }

    public function test_todo_tasks_are_tenant_isolated()
    {
        // Company A task
        $taskA = TodoTask::create([
            'company_id' => $this->companyA->id,
            'module' => 'ocean-import',
            'title' => 'Company A Secret Task',
            'is_active' => true,
        ]);

        // As User B, request tasks
        $res = $this->actingAs($this->userB)->getJson(route('api.todo-tasks.index'));
        $res->assertStatus(200);
        $taskIds = collect($res->json('tasks'))->pluck('id')->toArray();
        $this->assertNotContains($taskA->id, $taskIds);

        // As User B, attempt to update Company A's task -> must fail 404 or 500 (record not found)
        $updateRes = $this->actingAs($this->userB)->putJson(route('api.todo-tasks.update', $taskA->id), [
            'title' => 'Hacked Task',
        ]);
        $this->assertTrue(in_array($updateRes->status(), [404, 500]));

        // As User B, attempt to delete Company A's task
        $delRes = $this->actingAs($this->userB)->deleteJson(route('api.todo-tasks.destroy', $taskA->id));
        $this->assertTrue(in_array($delRes->status(), [404, 500]));

        // Clean up
        $taskA->forceDelete();
    }

    public function test_leads_are_tenant_isolated()
    {
        // Company A lead
        $leadA = Lead::create([
            'company_id' => $this->companyA->id,
            'company_name' => 'Secret Client A Ltd',
            'contact_person' => 'Secret Agent',
            'status' => 'new',
        ]);

        // As User B, request pipeline
        $res = $this->actingAs($this->userB)->get('/sales/pipeline');
        $res->assertStatus(200);
        $res->assertDontSee('Secret Client A Ltd');

        // As User B, attempt to delete Company A lead -> must 404
        $delRes = $this->actingAs($this->userB)->delete('/sales/leads/' . $leadA->id);
        $this->assertEquals(404, $delRes->status());

        // Clean up
        $leadA->forceDelete();
    }

    public function test_warehouse_inventory_items_are_tenant_isolated()
    {
        // Company A warehouse & inventory item
        $wh = TradePartner::firstOrCreate(
            ['company_id' => $this->companyA->id, 'code' => 'WHA1'],
            ['name' => 'Warehouse A', 'type' => 'WH', 'status' => 'BUSINESS']
        );

        $itemA = WarehouseInventoryItem::create([
            'company_id' => $this->companyA->id,
            'warehouse_id' => $wh->id,
            'sku' => 'SECRET-SKU-999',
            'item_name' => 'Top Secret Cargo',
            'on_hand_qty' => 500,
            'available_qty' => 500,
        ]);

        // As User B, request items
        $res = $this->actingAs($this->userB)->get(route('items.index'));
        $res->assertStatus(200);
        $res->assertDontSee('SECRET-SKU-999');

        // As User B, attempt to delete Company A item -> 404
        $delRes = $this->actingAs($this->userB)->delete(route('items.destroy', $itemA->id));
        $this->assertEquals(404, $delRes->status());

        // Clean up
        $itemA->forceDelete();
        $wh->forceDelete();
    }

    public function test_dashboard_metrics_do_not_leak_cross_tenant_volume()
    {
        // Create 3 shipments for Company A
        $shipments = [];
        for ($i = 0; $i < 3; $i++) {
            $shipments[] = OceanImport::create([
                'company_id' => $this->companyA->id,
                'file_no' => 'OI-ISO-A-' . $i . '-' . uniqid(),
                'mbl_no' => 'MBL-ISO-A-' . $i . '-' . uniqid(),
            ]);
        }

        // As User B, visit dashboard
        $res = $this->actingAs($this->userB)->get(route('dashboard'));
        $res->assertStatus(200);

        // User B's dashboard must not contain Company A's file numbers
        foreach ($shipments as $s) {
            $res->assertDontSee($s->file_no);
            $s->forceDelete();
        }
    }

    public function test_global_search_does_not_leak_records_cross_tenant()
    {
        $uniqueNo = 'SEARCH-LEAK-TEST-' . uniqid();
        $shipment = OceanImport::create([
            'company_id' => $this->companyA->id,
            'file_no' => $uniqueNo,
            'mbl_no' => 'MBL-' . $uniqueNo,
        ]);

        // As User B, search for this unique file number
        $res = $this->actingAs($this->userB)->getJson(route('api.global-search', ['q' => $uniqueNo]));
        $res->assertStatus(200);
        $res->assertJsonCount(0, 'records');

        $shipment->forceDelete();
    }
}
