<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\ShipmentMemoConfig;
use App\Services\ShipmentMemoAutoPopulationService;
use Illuminate\Support\Facades\DB;

class ShipmentMemoConfigMultiTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;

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
            ['subdomain' => 'c1memocfg'],
            ['name' => 'Company One Memo Config Test', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'c2memocfg'],
            ['name' => 'Company Two Memo Config Test', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_memocfg@fms.com'],
            [
                'name' => 'Admin C1 MemoCfg',
                'company_id' => $this->company1->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user1->company_id = $this->company1->id;
        $this->user1->status = 'Enable';
        $this->user1->save();

        $this->user2 = User::firstOrCreate(
            ['email' => 'admin_c2_memocfg@fms.com'],
            [
                'name' => 'Admin C2 MemoCfg',
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user2->company_id = $this->company2->id;
        $this->user2->status = 'Enable';
        $this->user2->save();
    }

    public function test_two_companies_can_have_independent_shipment_memo_configurations()
    {
        // Clean previous test configs for these companies
        ShipmentMemoConfig::withoutTenant()
            ->whereIn('company_id', [$this->company1->id, $this->company2->id])
            ->forceDelete();

        // 1. Company 1 enables 'carrier' auto-load
        $this->actingAs($this->user1);
        $response1 = $this->postJson('/api/shipment-memo-configs/bulk-save', [
            'items' => [
                [
                    'module'     => 'ocean-export',
                    'section'    => 'master_bl',
                    'field_name' => 'carrier',
                    'is_enabled' => true,
                    'order'      => 1,
                ]
            ]
        ]);
        $response1->assertStatus(200);

        // 2. Company 2 leaves 'carrier' disabled (or explicitly saves it disabled)
        $this->actingAs($this->user2);
        $response2 = $this->postJson('/api/shipment-memo-configs/bulk-save', [
            'items' => [
                [
                    'module'     => 'ocean-export',
                    'section'    => 'master_bl',
                    'field_name' => 'carrier',
                    'is_enabled' => false,
                    'order'      => 1,
                ]
            ]
        ]);
        $response2->assertStatus(200);

        // 3. Verify Database has 2 distinct rows with identical module/section/field_name
        $this->assertDatabaseHas('shipment_memo_configs', [
            'company_id' => $this->company1->id,
            'module'     => 'ocean-export',
            'section'    => 'master_bl',
            'field_name' => 'carrier',
            'is_enabled' => true,
        ]);

        $this->assertDatabaseHas('shipment_memo_configs', [
            'company_id' => $this->company2->id,
            'module'     => 'ocean-export',
            'section'    => 'master_bl',
            'field_name' => 'carrier',
            'is_enabled' => false,
        ]);

        // 4. Querying check endpoint as Company 1 returns is_enabled = true
        $this->actingAs($this->user1);
        $check1 = $this->getJson('/api/shipment-memo-configs/check?module=ocean-export&section=master_bl&field_name=carrier');
        $check1->assertStatus(200);
        $this->assertTrue($check1->json('is_enabled'));

        // 5. Querying check endpoint as Company 2 returns is_enabled = false
        $this->actingAs($this->user2);
        $check2 = $this->getJson('/api/shipment-memo-configs/check?module=ocean-export&section=master_bl&field_name=carrier');
        $check2->assertStatus(200);
        $this->assertFalse($check2->json('is_enabled'));
    }

    public function test_auto_population_service_respects_tenant_company()
    {
        // Clean previous test configs
        ShipmentMemoConfig::withoutTenant()
            ->whereIn('company_id', [$this->company1->id, $this->company2->id])
            ->forceDelete();

        // Company 1 configures: carrier = true
        ShipmentMemoConfig::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'module'     => 'ocean-export',
            'section'    => 'master_bl',
            'field_name' => 'carrier',
            'is_enabled' => true,
            'order'      => 0,
        ]);

        // Company 2 configures: carrier = false, consignee = true
        ShipmentMemoConfig::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'module'     => 'ocean-export',
            'section'    => 'master_bl',
            'field_name' => 'carrier',
            'is_enabled' => false,
            'order'      => 0,
        ]);
        ShipmentMemoConfig::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'module'     => 'ocean-export',
            'section'    => 'master_bl',
            'field_name' => 'consignee',
            'is_enabled' => true,
            'order'      => 1,
        ]);

        $service = new ShipmentMemoAutoPopulationService();

        // Check enabled fields for Company 1
        $c1Fields = $service->getEnabledFields('ocean-export', 'master_bl', $this->company1->id);
        $this->assertEquals(['carrier'], $c1Fields);

        // Check enabled fields for Company 2
        $c2Fields = $service->getEnabledFields('ocean-export', 'master_bl', $this->company2->id);
        $this->assertEquals(['consignee'], $c2Fields);

        // Check auto population enabled status per tenant
        $this->assertTrue($service->isAutoPopulationEnabled('ocean-export', 'master_bl', $this->company1->id));
        $this->assertTrue($service->isAutoPopulationEnabled('ocean-export', 'master_bl', $this->company2->id));

        // In house_bl neither has enabled fields
        $this->assertFalse($service->isAutoPopulationEnabled('ocean-export', 'house_bl', $this->company1->id));
        $this->assertFalse($service->isAutoPopulationEnabled('ocean-export', 'house_bl', $this->company2->id));
    }
}
