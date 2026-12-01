<?php

namespace Tests\Feature;

use App\Models\BillingCode;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingCodeMultiTenantIsolationTest extends TestCase
{
    private Company $c1;
    private Company $c2;
    private User $u1;
    private User $u2;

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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'c1billing'], ['name' => 'First Corp Billing', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'c2billing'], ['name' => 'Second Corp Billing', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'tenant1_billing@example.com'],
            ['name' => 'Tenant 1 Billing User', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'tenant2_billing@example.com'],
            ['name' => 'Tenant 2 Billing User', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();
    }

    public function test_two_different_companies_can_create_identical_billing_code()
    {
        $sharedCode = 'FRT-' . strtoupper(substr(uniqid(), -5));

        // Company 1 creates billing code
        $this->actingAs($this->u1);
        $res1 = $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [
                [
                    'code' => $sharedCode,
                    'name_eng' => 'Ocean Freight C1',
                    'is_active' => true,
                ]
            ]
        ]);
        $res1->assertOk();
        $this->assertTrue($res1->json('success'));

        $b1 = BillingCode::withoutGlobalScopes()->where('company_id', $this->c1->id)->where('code', $sharedCode)->first();
        $this->assertNotNull($b1);
        $this->assertEquals($this->c1->id, $b1->company_id);

        // Company 2 creates billing code with the EXACT SAME code
        $this->actingAs($this->u2);
        $res2 = $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [
                [
                    'code' => $sharedCode,
                    'name_eng' => 'Ocean Freight C2',
                    'is_active' => true,
                ]
            ]
        ]);
        $res2->assertOk();
        $this->assertTrue($res2->json('success'));

        $b2 = BillingCode::withoutGlobalScopes()->where('company_id', $this->c2->id)->where('code', $sharedCode)->first();
        $this->assertNotNull($b2);
        $this->assertEquals($this->c2->id, $b2->company_id);
    }

    public function test_same_company_cannot_duplicate_billing_code()
    {
        $code = 'DOC-' . strtoupper(substr(uniqid(), -5));

        $this->actingAs($this->u1);
        $res1 = $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [
                [
                    'code' => $code,
                    'name_eng' => 'Documentation Fee',
                    'is_active' => true,
                ]
            ]
        ]);
        $res1->assertOk();

        // Attempt to create duplicate code within same company
        $res2 = $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [
                [
                    'code' => $code,
                    'name_eng' => 'Duplicate Documentation Fee',
                    'is_active' => true,
                ]
            ]
        ]);
        $res2->assertStatus(422);
        $this->assertFalse($res2->json('success'));
        $this->assertStringContainsString('Billing code already exists', $res2->json('message'));
    }

    public function test_billing_codes_list_is_strictly_scoped_to_current_company()
    {
        $code1 = 'C1-' . strtoupper(substr(uniqid(), -5));
        $code2 = 'C2-' . strtoupper(substr(uniqid(), -5));

        $this->actingAs($this->u1);
        $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [['code' => $code1, 'name_eng' => 'Code One', 'is_active' => true]]
        ])->assertOk();

        $this->actingAs($this->u2);
        $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [['code' => $code2, 'name_eng' => 'Code Two', 'is_active' => true]]
        ])->assertOk();

        // Company 1 user queries codes
        $this->actingAs($this->u1);
        $res = $this->getJson(route('api.billing-codes.index'));
        $res->assertOk();
        $codes = collect($res->json('codes'));

        $this->assertTrue($codes->pluck('code')->contains($code1));
        $this->assertFalse($codes->pluck('code')->contains($code2));
    }

    public function test_cross_tenant_billing_code_cannot_be_tampered_or_deleted()
    {
        // Billing code belonging to Company 2
        $b2 = BillingCode::withoutGlobalScopes()->create([
            'company_id' => $this->c2->id,
            'code' => 'THC-' . strtoupper(substr(uniqid(), -5)),
            'name_eng' => 'Terminal Handling C2',
            'is_active' => true,
        ]);

        // Company 1 attempts to delete Company 2's billing code
        $this->actingAs($this->u1);
        $delRes = $this->deleteJson(route('api.billing-codes.destroy', $b2->id));
        // It should either return 404 or fail safely because TenantScope hides b2
        $this->assertTrue(in_array($delRes->status(), [404, 500]));
        $this->assertDatabaseHas('billing_codes', ['id' => $b2->id]);

        // Company 1 attempts to update Company 2's code via bulkSave
        $updateRes = $this->postJson(route('api.billing-codes.bulk-save'), [
            'codes' => [
                [
                    'id' => $b2->id,
                    'code' => 'TAMPERED',
                    'name_eng' => 'Tampered Name',
                ]
            ]
        ]);
        $updateRes->assertOk();

        // Ensure C2's record remains untouched
        $b2Fresh = BillingCode::withoutGlobalScopes()->find($b2->id);
        $this->assertNotEquals('TAMPERED', $b2Fresh->code);
        $this->assertEquals($this->c2->id, $b2Fresh->company_id);
    }
}
