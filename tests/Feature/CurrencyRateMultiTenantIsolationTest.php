<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Services\AccountingLedgerService;
use Illuminate\Support\Facades\DB;

class CurrencyRateMultiTenantIsolationTest extends TestCase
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
            ['subdomain' => 'c1currate'],
            ['name' => 'Company One Currency Rate Test', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'c2currate'],
            ['name' => 'Company Two Currency Rate Test', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_currate@fms.com'],
            [
                'name' => 'Admin C1 CurRate',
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
            ['email' => 'admin_c2_currate@fms.com'],
            [
                'name' => 'Admin C2 CurRate',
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

    public function test_tenants_have_isolated_currency_rates_without_bleed()
    {
        $today = date('Y-m-d');

        // Clean previous rates for EUR for test companies
        CurrencyRate::withoutTenant()
            ->whereIn('company_id', [$this->company1->id, $this->company2->id])
            ->forceDelete();

        // 1. Company 1 sets EUR -> USD rate to 1.05
        $this->actingAs($this->user1);
        $resp1 = $this->postJson('/api/currency-rates/bulk-save', [
            'rates' => [
                [
                    'from_currency' => 'EUR',
                    'to_currency'   => 'USD',
                    'as_of_date'    => $today,
                    'rate_internal' => 1.05,
                    'rate_external' => 1.05,
                    'remark'        => 'Company 1 Rate',
                ]
            ]
        ]);
        $resp1->assertStatus(200);

        // 2. Company 2 sets EUR -> USD rate to 1.25
        $this->actingAs($this->user2);
        $resp2 = $this->postJson('/api/currency-rates/bulk-save', [
            'rates' => [
                [
                    'from_currency' => 'EUR',
                    'to_currency'   => 'USD',
                    'as_of_date'    => $today,
                    'rate_internal' => 1.25,
                    'rate_external' => 1.25,
                    'remark'        => 'Company 2 Rate',
                ]
            ]
        ]);
        $resp2->assertStatus(200);

        // 3. Querying Company 1 rates list returns only Company 1's 1.05 rate
        $this->actingAs($this->user1);
        $get1 = $this->getJson('/api/currency-rates?from_currency=EUR');
        $get1->assertStatus(200);
        $rates1 = collect($get1->json('rates'));
        $this->assertCount(1, $rates1);
        $this->assertEquals(1.05, (float) $rates1->first()['rate_internal']);

        // 4. Querying Company 2 rates list returns only Company 2's 1.25 rate
        $this->actingAs($this->user2);
        $get2 = $this->getJson('/api/currency-rates?from_currency=EUR');
        $get2->assertStatus(200);
        $rates2 = collect($get2->json('rates'));
        $this->assertCount(1, $rates2);
        $this->assertEquals(1.25, (float) $rates2->first()['rate_internal']);

        // 5. AccountingLedgerService respects each tenant's rate
        $c1USD = AccountingLedgerService::toUSD(105, 'EUR', null, $this->company1->id);
        $this->assertEquals(100.0, $c1USD); // 105 / 1.05 = 100.0

        $c2USD = AccountingLedgerService::toUSD(125, 'EUR', null, $this->company2->id);
        $this->assertEquals(100.0, $c2USD); // 125 / 1.25 = 100.0
    }

    public function test_cross_tenant_currency_rate_tamper_and_deletion_blocked()
    {
        $today = date('Y-m-d');

        // Create a currency rate for Company 2
        $c2Rate = CurrencyRate::withoutTenant()->create([
            'company_id'    => $this->company2->id,
            'from_currency' => 'GBP',
            'to_currency'   => 'USD',
            'as_of_date'    => $today,
            'rate_internal' => 1.30,
            'rate_external' => 1.30,
            'remark'        => 'C2 Rate',
        ]);

        try {
            // Company 1 tries to delete Company 2's rate via IDOR
            $this->actingAs($this->user1);
            $deleteResp = $this->deleteJson('/api/currency-rates/' . $c2Rate->id);
            $deleteResp->assertStatus(200);

            // Company 2's record must still exist in the database!
            $this->assertDatabaseHas('currency_rates', [
                'id'         => $c2Rate->id,
                'company_id' => $this->company2->id,
            ]);

            // Company 1 tries to update Company 2's rate via bulk-save IDOR
            $updateResp = $this->postJson('/api/currency-rates/bulk-save', [
                'rates' => [
                    [
                        'id'            => $c2Rate->id,
                        'from_currency' => 'GBP',
                        'to_currency'   => 'USD',
                        'as_of_date'    => $today,
                        'rate_internal' => 9.99,
                        'rate_external' => 9.99,
                    ]
                ]
            ]);
            $updateResp->assertStatus(200);

            // Verify Company 2's rate is untouched
            $freshC2Rate = CurrencyRate::withoutTenant()->find($c2Rate->id);
            $this->assertEquals(1.30, (float) $freshC2Rate->rate_internal);
        } finally {
            $c2Rate->forceDelete();
        }
    }
}
