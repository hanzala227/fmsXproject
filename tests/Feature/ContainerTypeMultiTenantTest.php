<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ContainerType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContainerTypeMultiTenantTest extends TestCase
{
    private Company $c1;
    private Company $c2;
    private User $u1;
    private User $u2;
    private ContainerType $sysType;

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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'ct-c1'], ['name' => 'Container Corp 1', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'ct-c2'], ['name' => 'Container Corp 2', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'ct_admin1@example.com'],
            ['name' => 'CT Admin 1', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'ct_admin2@example.com'],
            ['name' => 'CT Admin 2', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();

        // Ensure system default 20GP exists
        $this->sysType = ContainerType::firstOrCreate(
            ['code' => '20GP', 'company_id' => null],
            ['name' => '20GP', 'description' => '20FT GENERAL PURPOSE', 'teu' => 1.0, 'is_active' => true]
        );
    }

    /**
     * Tenant cannot modify system default container type.
     */
    public function test_tenant_cannot_modify_or_delete_system_default_container_type(): void
    {
        $this->actingAs($this->u1);

        $updateResp = $this->putJson("/api/container-types/{$this->sysType->id}", [
            'code' => '20GP-MOD',
            'description' => 'Modified System Container',
        ]);
        $updateResp->assertStatus(403);

        $deleteResp = $this->deleteJson("/api/container-types/{$this->sysType->id}");
        $deleteResp->assertStatus(403);
    }

    /**
     * Tenant can create custom container type and it is scoped to their company.
     */
    public function test_tenant_can_create_custom_container_type(): void
    {
        $this->actingAs($this->u1);

        $code = 'CUST-' . uniqid();
        $response = $this->postJson('/api/container-types', [
            'code' => $code,
            'name' => 'Custom C1 Container',
            'description' => 'Custom container description',
            'teu' => 1.5,
            'is_active' => true,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $created = ContainerType::where('code', $code)->first();
        $this->assertNotNull($created);
        $this->assertEquals($this->c1->id, $created->company_id);
    }

    /**
     * Tenant 2 cannot see, update, or delete Tenant 1's custom container type.
     */
    public function test_tenant2_cannot_access_tenant1_custom_container_type(): void
    {
        $c1Type = ContainerType::create([
            'company_id' => $this->c1->id,
            'code' => 'PRIV-' . uniqid(),
            'name' => 'Private C1 Type',
            'description' => 'Private to C1',
            'teu' => 2.0,
            'is_active' => true,
        ]);

        $this->actingAs($this->u2);

        // Update attempt by tenant 2
        $updateResp = $this->putJson("/api/container-types/{$c1Type->id}", [
            'code' => 'HACKED',
            'description' => 'Tampered description',
        ]);
        $updateResp->assertStatus(403);

        // Delete attempt by tenant 2
        $deleteResp = $this->deleteJson("/api/container-types/{$c1Type->id}");
        $deleteResp->assertStatus(403);

        // Dropdown check for tenant 2: must not contain C1 private type
        $dropdownResp = $this->getJson('/api/dropdown-options/container-types');
        $dropdownResp->assertStatus(200);
        $codes = collect($dropdownResp->json('data'))->pluck('code')->all();
        $this->assertContains('20GP', $codes); // System default present
        $this->assertNotContains($c1Type->code, $codes); // C1 private absent
    }

    /**
     * Two different companies can use identical custom container type code.
     */
    public function test_two_companies_can_use_identical_custom_container_code(): void
    {
        $sharedCode = 'SHARED-CT-' . uniqid();

        $t1 = ContainerType::create([
            'company_id' => $this->c1->id,
            'code' => $sharedCode,
            'name' => 'C1 Version',
            'description' => 'C1 Description',
            'teu' => 1.0,
            'is_active' => true,
        ]);

        $t2 = ContainerType::create([
            'company_id' => $this->c2->id,
            'code' => $sharedCode,
            'name' => 'C2 Version',
            'description' => 'C2 Description',
            'teu' => 1.0,
            'is_active' => true,
        ]);

        $this->assertNotEquals($t1->id, $t2->id);
        $this->assertEquals($sharedCode, $t1->code);
        $this->assertEquals($sharedCode, $t2->code);
    }
}
