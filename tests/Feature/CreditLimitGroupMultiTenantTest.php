<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\CreditLimitGroup;
use Illuminate\Support\Facades\DB;

class CreditLimitGroupMultiTenantTest extends TestCase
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
            ['name' => 'Company One Credit'],
            ['subdomain' => 'c1credit', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Credit'],
            ['subdomain' => 'c2credit', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_credit@fms.com'],
            [
                'name' => 'Admin C1 Credit',
                'password' => bcrypt('password123'),
                'company_id' => $this->company1->id,
                'status' => 'Enable',
            ]
        );
        $this->user1->update(['company_id' => $this->company1->id, 'status' => 'Enable']);

        $this->user2 = User::firstOrCreate(
            ['email' => 'admin_c2_credit@fms.com'],
            [
                'name' => 'Admin C2 Credit',
                'password' => bcrypt('password123'),
                'company_id' => $this->company2->id,
                'status' => 'Enable',
            ]
        );
        $this->user2->update(['company_id' => $this->company2->id, 'status' => 'Enable']);
    }

    public function test_different_tenants_can_create_credit_limit_groups_with_identical_name()
    {
        $groupName = 'Tier 1 Standard Credit - ' . uniqid();

        // 1. Company 1 creates group with identical name
        $res1 = $this->actingAs($this->user1)
            ->postJson(route('trade-partner.credit-limit-groups.store'), [
                'name' => $groupName,
                'description' => 'Company 1 Standard Terms',
                'payment_type' => 'CREDIT',
                'credit_term_unit' => 'Days',
                'credit_term_days' => 30,
                'credit_limit' => 50000.00,
            ]);

        $res1->assertStatus(200)
            ->assertJson(['success' => true]);

        // 2. Company 2 creates group with the exact same name
        $res2 = $this->actingAs($this->user2)
            ->postJson(route('trade-partner.credit-limit-groups.store'), [
                'name' => $groupName,
                'description' => 'Company 2 Standard Terms',
                'payment_type' => 'CREDIT',
                'credit_term_unit' => 'Days',
                'credit_term_days' => 45,
                'credit_limit' => 75000.00,
            ]);

        $res2->assertStatus(200)
            ->assertJson(['success' => true]);

        // Verify database holds both records under respective company_ids
        $group1 = CreditLimitGroup::withoutTenant()
            ->where('company_id', $this->company1->id)
            ->where('name', $groupName)
            ->first();

        $group2 = CreditLimitGroup::withoutTenant()
            ->where('company_id', $this->company2->id)
            ->where('name', $groupName)
            ->first();

        $this->assertNotNull($group1);
        $this->assertNotNull($group2);
        $this->assertNotEquals($group1->id, $group2->id);
        $this->assertEquals(50000.00, (float)$group1->credit_limit);
        $this->assertEquals(75000.00, (float)$group2->credit_limit);
    }

    public function test_same_tenant_duplicate_credit_group_name_is_rejected()
    {
        $groupName = 'VIP Exclusive Credit - ' . uniqid();

        $this->actingAs($this->user1)
            ->postJson(route('trade-partner.credit-limit-groups.store'), [
                'name' => $groupName,
                'credit_term_days' => 60,
                'credit_limit' => 100000.00,
            ])
            ->assertStatus(200);

        // Attempt duplicate in same company
        $duplicate = $this->actingAs($this->user1)
            ->postJson(route('trade-partner.credit-limit-groups.store'), [
                'name' => $groupName,
                'credit_term_days' => 90,
                'credit_limit' => 120000.00,
            ]);

        $duplicate->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_credit_limit_groups_list_is_scoped_to_current_tenant()
    {
        $c1Name = 'C1 Exclusive Tier ' . uniqid();
        $c2Name = 'C2 Exclusive Tier ' . uniqid();

        CreditLimitGroup::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'name' => $c1Name,
            'credit_limit' => 10000.00,
        ]);

        CreditLimitGroup::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'name' => $c2Name,
            'credit_limit' => 20000.00,
        ]);

        // Request as User 1
        $res1 = $this->actingAs($this->user1)
            ->getJson(route('trade-partner.credit-limit-groups.list'));

        $res1->assertStatus(200);
        $c1Names = collect($res1->json('data'))->pluck('name')->toArray();
        $this->assertContains($c1Name, $c1Names);
        $this->assertNotContains($c2Name, $c1Names);

        // Request as User 2
        $res2 = $this->actingAs($this->user2)
            ->getJson(route('trade-partner.credit-limit-groups.list'));

        $res2->assertStatus(200);
        $c2Names = collect($res2->json('data'))->pluck('name')->toArray();
        $this->assertContains($c2Name, $c2Names);
        $this->assertNotContains($c1Name, $c2Names);
    }

    public function test_cross_tenant_update_and_delete_are_blocked()
    {
        $c2Group = CreditLimitGroup::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'name' => 'C2 Group for Cross-Tenant Check ' . uniqid(),
            'credit_limit' => 30000.00,
        ]);

        // User 1 tries to update User 2's group -> ModelNotFoundException -> 404
        $updateRes = $this->actingAs($this->user1)
            ->putJson(route('trade-partner.credit-limit-groups.update', $c2Group->id), [
                'name' => 'Hacked Name',
                'credit_limit' => 999999.00,
            ]);

        $updateRes->assertStatus(404);

        // User 1 tries to delete User 2's group -> ModelNotFoundException -> 404
        $deleteRes = $this->actingAs($this->user1)
            ->deleteJson(route('trade-partner.credit-limit-groups.destroy', $c2Group->id));

        $deleteRes->assertStatus(404);

        // Verify in DB that C2's group is intact
        $this->assertDatabaseHas('credit_limit_groups', [
            'id' => $c2Group->id,
            'name' => $c2Group->name,
            'company_id' => $this->company2->id,
        ]);
    }
}
