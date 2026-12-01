<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\TradePartner;
use App\Models\User;
use Tests\TestCase;

class TradePartnerMultiTenantCodeTest extends TestCase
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

    public function test_different_tenants_can_create_partner_with_identical_code()
    {
        $compA = Company::firstOrCreate(['name' => 'Tenant Alpha Shipping'], ['status' => 'active']);
        $compB = Company::firstOrCreate(['name' => 'Tenant Beta Shipping'], ['status' => 'active']);

        $userA = User::firstOrCreate(['email' => 'admin_alpha@example.com'], [
            'name' => 'Admin Alpha',
            'password' => bcrypt('password123'),
            'company_id' => $compA->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $userA->status = 'Enable';
        $userA->save();

        $userB = User::firstOrCreate(['email' => 'admin_beta@example.com'], [
            'name' => 'Admin Beta',
            'password' => bcrypt('password123'),
            'company_id' => $compB->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $userB->status = 'Enable';
        $userB->save();

        $sharedCode = 'MSK-' . uniqid();

        // Tenant A creates partner with sharedCode
        $partnerA = TradePartner::withoutTenant()->create([
            'company_id' => $compA->id,
            'type'       => 'CARRIER',
            'code'       => $sharedCode,
            'name'       => 'Maersk Line A',
            'print_name' => 'Maersk A',
            'country_id' => 1,
        ]);

        // Tenant B creates partner with SAME sharedCode (Must succeed without 1062 duplicate error)
        $partnerB = TradePartner::withoutTenant()->create([
            'company_id' => $compB->id,
            'type'       => 'CARRIER',
            'code'       => $sharedCode,
            'name'       => 'Maersk Line B',
            'print_name' => 'Maersk B',
            'country_id' => 1,
        ]);

        try {
            $this->assertEquals($sharedCode, $partnerA->code);
            $this->assertEquals($sharedCode, $partnerB->code);
            $this->assertNotEquals($partnerA->company_id, $partnerB->company_id);

            // Verify both exist in database under their respective company
            $this->assertDatabaseHas('trade_partners', [
                'id' => $partnerA->id,
                'company_id' => $compA->id,
                'code' => $sharedCode,
            ]);
            $this->assertDatabaseHas('trade_partners', [
                'id' => $partnerB->id,
                'company_id' => $compB->id,
                'code' => $sharedCode,
            ]);
        } finally {
            $partnerA->forceDelete();
            $partnerB->forceDelete();
        }
    }

    public function test_same_tenant_duplicate_code_is_rejected_by_validation()
    {
        $comp = Company::firstOrCreate(['name' => 'Tenant Alpha Shipping'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'admin_alpha@example.com'], [
            'name' => 'Admin Alpha',
            'password' => bcrypt('password123'),
            'company_id' => $comp->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $code = 'CUST-' . uniqid();

        $partner = TradePartner::withoutTenant()->create([
            'company_id' => $comp->id,
            'type'       => 'CLIENT',
            'code'       => $code,
            'name'       => 'First Customer',
            'print_name' => 'First Customer',
            'country_id' => 1,
        ]);

        try {
            // Attempting to create duplicate within same company should be rejected with 422
            $response = $this->actingAs($user)->post(route('trade-partner.store'), [
                'type' => 'CLIENT',
                'code' => $code,
                'name' => 'Second Customer With Same Code',
                'print_name' => 'Second Customer',
                'country_id' => 1,
            ]);

            $response->assertSessionHasErrors(['code']);
        } finally {
            $partner->forceDelete();
        }
    }
}
