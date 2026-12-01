<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\AccountingPayment;
use App\Models\Currency;
use App\Models\TradePartner;
use Illuminate\Support\Facades\DB;

class PaymentBankTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;
    protected $currency;
    protected $partner1;
    protected $partner2;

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
            ['name' => 'Company One Bank Test'],
            ['subdomain' => 'c1bank', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Bank Test'],
            ['subdomain' => 'c2bank', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_bank@fms.com'],
            [
                'name' => 'Admin C1 Bank',
                'password' => bcrypt('password123'),
                'company_id' => $this->company1->id,
                'status' => 'Enable',
            ]
        );
        $this->user1->update(['company_id' => $this->company1->id, 'status' => 'Enable']);

        $this->user2 = User::firstOrCreate(
            ['email' => 'admin_c2_bank@fms.com'],
            [
                'name' => 'Admin C2 Bank',
                'password' => bcrypt('password123'),
                'company_id' => $this->company2->id,
                'status' => 'Enable',
            ]
        );
        $this->user2->update(['company_id' => $this->company2->id, 'status' => 'Enable']);

        $this->currency = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'exchange_rate' => 1.0]
        );

        $this->partner1 = TradePartner::withoutTenant()->firstOrCreate(
            ['code' => 'PART-C1-B-' . uniqid()],
            [
                'name' => 'Partner C1 ' . uniqid(),
                'type' => 'CLIENT',
                'company_id' => $this->company1->id,
            ]
        );

        $this->partner2 = TradePartner::withoutTenant()->firstOrCreate(
            ['code' => 'PART-C2-B-' . uniqid()],
            [
                'name' => 'Partner C2 ' . uniqid(),
                'type' => 'CLIENT',
                'company_id' => $this->company2->id,
            ]
        );
    }

    public function test_payment_boot_callback_auto_resolves_bank_strictly_within_tenant()
    {
        $bankName = 'Shared Bank Name ' . uniqid();

        // 1. Create bank in Company 1
        $bank1Id = DB::table('banks')->insertGetId([
            'company_id' => $this->company1->id,
            'bank_name' => $bankName,
            'currency' => 'USD',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Create bank with same name in Company 2
        $bank2Id = DB::table('banks')->insertGetId([
            'company_id' => $this->company2->id,
            'bank_name' => $bankName,
            'currency' => 'USD',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertNotEquals($bank1Id, $bank2Id);

        // 3. Create payment in Company 2 with bank_name set but bank_id null
        $payment = AccountingPayment::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'payment_no' => 'PAY-C2-BANK-' . uniqid(),
            'payment_date' => now()->toDateString(),
            'trade_partner_id' => $this->partner2->id,
            'currency_id' => $this->currency->id,
            'amount' => 500.00,
            'method' => 'CHECK',
            'type' => 'RECEIVED',
            'bank_name' => $bankName,
            'bank_id' => null,
        ]);

        // Payment bank_id MUST be Bank 2's ID, NEVER Bank 1's ID
        $this->assertEquals($bank2Id, $payment->bank_id);
    }

    public function test_payment_boot_callback_never_attaches_other_tenant_bank_when_no_local_match()
    {
        $uniqueBankName = 'Only Company 1 Bank ' . uniqid();

        // 1. Create bank only in Company 1
        $bank1Id = DB::table('banks')->insertGetId([
            'company_id' => $this->company1->id,
            'bank_name' => $uniqueBankName,
            'currency' => 'USD',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Create payment in Company 2 attempting to use that bank name
        $payment = AccountingPayment::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'payment_no' => 'PAY-C2-NO-LEAK-' . uniqid(),
            'payment_date' => now()->toDateString(),
            'trade_partner_id' => $this->partner2->id,
            'currency_id' => $this->currency->id,
            'amount' => 750.00,
            'method' => 'CHECK',
            'type' => 'RECEIVED',
            'bank_name' => $uniqueBankName,
            'bank_id' => null,
        ]);

        // Payment bank_id MUST remain null, NEVER leak Bank 1's ID
        $this->assertNull($payment->bank_id);
        $this->assertNotEquals($bank1Id, $payment->bank_id);
    }

    public function test_store_payment_request_rejects_cross_tenant_bank_id()
    {
        // 1. Create bank in Company 1
        $bank1Id = DB::table('banks')->insertGetId([
            'company_id' => $this->company1->id,
            'bank_name' => 'Company 1 Exclusive Bank ' . uniqid(),
            'currency' => 'USD',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. User 2 from Company 2 tries to submit payment referencing Company 1's bank_id
        $res = $this->actingAs($this->user2)
            ->postJson(route('accounting.payment.store'), [
                'payment_no' => 'PAY-C2-TAMPER-' . uniqid(),
                'payment_date' => now()->toDateString(),
                'trade_partner_id' => $this->partner2->id,
                'currency_id' => $this->currency->id,
                'amount' => 100.00,
                'method' => 'CHECK',
                'type' => 'RECEIVED',
                'bank_id' => $bank1Id,
                'bank_name' => 'Some Bank',
            ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['bank_id']);
    }
}
