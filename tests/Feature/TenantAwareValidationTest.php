<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\OceanImport;
use App\Models\TradePartner;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class TenantAwareValidationTest extends TestCase
{
    private Company $c1;
    private Company $c2;
    private User $u1;
    private User $u2;
    private User $superAdmin;
    private TradePartner $tp1;
    private TradePartner $tp2;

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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'val-c1'], ['name' => 'Validation Corp 1', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'val-c2'], ['name' => 'Validation Corp 2', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'val_user_c1@example.com'],
            ['name' => 'User C1', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'val_user_c2@example.com'],
            ['name' => 'User C2', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();

        $this->superAdmin = User::firstOrCreate(
            ['email' => 'val_superadmin@example.com'],
            ['name' => 'Super Admin', 'role' => 'SuperAdmin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );

        $this->tp1 = TradePartner::withoutGlobalScopes()->firstOrCreate(
            ['code' => 'VAL-TP1', 'company_id' => $this->c1->id],
            ['name' => 'C1 Partner', 'type' => 'customer']
        );
        $this->tp2 = TradePartner::withoutGlobalScopes()->firstOrCreate(
            ['code' => 'VAL-TP2', 'company_id' => $this->c2->id],
            ['name' => 'C2 Partner', 'type' => 'customer']
        );
    }

    /**
     * Tenant user validating their own trade partner succeeds.
     */
    public function test_tenant_user_can_validate_own_trade_partner(): void
    {
        $this->actingAs($this->u1);

        $v = Validator::make(['partner_id' => $this->tp1->id], [
            'partner_id' => 'required|exists:trade_partners,id',
        ]);

        $this->assertFalse($v->fails());
    }

    /**
     * Tenant user validating another tenant's trade partner is rejected.
     */
    public function test_tenant_user_cannot_validate_cross_tenant_trade_partner(): void
    {
        $this->actingAs($this->u1);

        $v = Validator::make(['partner_id' => $this->tp2->id], [
            'partner_id' => 'required|exists:trade_partners,id',
        ]);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('partner_id', $v->errors()->toArray());
    }

    /**
     * Multi-count (array) validation also rejects cross-tenant IDs.
     */
    public function test_multi_count_validation_rejects_cross_tenant_ids(): void
    {
        $this->actingAs($this->u1);

        $v = Validator::make(['partner_ids' => [$this->tp1->id, $this->tp2->id]], [
            'partner_ids' => 'required|array|exists:trade_partners,id',
        ]);

        $this->assertTrue($v->fails());
    }

    /**
     * SuperAdmin can validate cross-tenant IDs.
     */
    public function test_super_admin_can_validate_across_tenants(): void
    {
        $this->actingAs($this->superAdmin);

        $v = Validator::make(['partner_id' => $this->tp2->id], [
            'partner_id' => 'required|exists:trade_partners,id',
        ]);

        $this->assertFalse($v->fails());
    }

    /**
     * Cross-tenant shipment ID validation is rejected.
     */
    public function test_cross_tenant_shipment_validation_is_rejected(): void
    {
        $shipmentC2 = OceanImport::withoutGlobalScopes()->firstOrCreate(
            ['file_no' => 'VAL-OI-C2', 'company_id' => $this->c2->id],
            ['mbl_no' => 'MBL-VAL-2', 'status' => 'Active']
        );

        $this->actingAs($this->u1);

        $v = Validator::make(['shipment_id' => $shipmentC2->id], [
            'shipment_id' => 'required|exists:ocean_imports,id',
        ]);

        $this->assertTrue($v->fails());
    }
}
