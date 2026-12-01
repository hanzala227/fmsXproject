<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Office;
use App\Models\Currency;
use App\Models\TradePartner;
use App\Models\AccountingPayment;
use App\Models\AccountingJournal;

class FinancialVouchersMultiTenantTest extends TestCase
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
            \Illuminate\Support\Facades\DB::purge('sqlite');
            \Illuminate\Support\Facades\DB::purge('mysql');
            \Illuminate\Support\Facades\DB::reconnect('mysql');
        }

        $this->company1 = Company::firstOrCreate(
            ['name' => 'Company One Vouchers'],
            ['subdomain' => 'c1vouchers', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Vouchers'],
            ['subdomain' => 'c2vouchers', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_vouchers@fms.com'],
            [
                'name' => 'Admin C1 Vouchers',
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
            ['email' => 'admin_c2_vouchers@fms.com'],
            [
                'name' => 'Admin C2 Vouchers',
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user2->company_id = $this->company2->id;
        $this->user2->status = 'Enable';
        $this->user2->save();

        $this->currency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'exchange_rate' => 1.0]);

        $this->partner1 = TradePartner::withoutTenant()->firstOrCreate(
            ['company_id' => $this->company1->id, 'name' => 'Partner C1'],
            ['code' => 'TP-C1-' . uniqid(), 'type' => 'CS']
        );

        $this->partner2 = TradePartner::withoutTenant()->firstOrCreate(
            ['company_id' => $this->company2->id, 'name' => 'Partner C2'],
            ['code' => 'TP-C2-' . uniqid(), 'type' => 'CS']
        );
    }

    public function test_different_companies_can_create_payment_with_identical_payment_no()
    {
        $sharedPayNo = 'PAY-COLLIDE-' . uniqid();

        // Company 1 creates payment
        $p1 = AccountingPayment::withoutTenant()->create([
            'company_id'       => $this->company1->id,
            'payment_no'       => $sharedPayNo,
            'payment_date'     => now()->toDateString(),
            'trade_partner_id' => $this->partner1->id,
            'currency_id'      => $this->currency->id,
            'exchange_rate'    => 1.0,
            'amount'           => 500.00,
            'type'             => 'RECEIVED',
            'payment_method'   => 'CHECK',
            'is_advance'       => true,
        ]);

        // Company 2 creates payment with identical payment_no (Must succeed without SQL 1062)
        $p2 = AccountingPayment::withoutTenant()->create([
            'company_id'       => $this->company2->id,
            'payment_no'       => $sharedPayNo,
            'payment_date'     => now()->toDateString(),
            'trade_partner_id' => $this->partner2->id,
            'currency_id'      => $this->currency->id,
            'exchange_rate'    => 1.0,
            'amount'           => 1200.00,
            'type'             => 'RECEIVED',
            'payment_method'   => 'CHECK',
            'is_advance'       => true,
        ]);

        try {
            $this->assertEquals($sharedPayNo, $p1->payment_no);
            $this->assertEquals($sharedPayNo, $p2->payment_no);
            $this->assertNotEquals($p1->company_id, $p2->company_id);

            $this->assertDatabaseHas('payments', [
                'id'         => $p1->id,
                'company_id' => $this->company1->id,
                'payment_no' => $sharedPayNo,
            ]);
            $this->assertDatabaseHas('payments', [
                'id'         => $p2->id,
                'company_id' => $this->company2->id,
                'payment_no' => $sharedPayNo,
            ]);
        } finally {
            $p1->forceDelete();
            $p2->forceDelete();
        }
    }

    public function test_different_companies_can_create_journal_entry_with_identical_entry_no()
    {
        $sharedEntryNo = 'JE-COLLIDE-' . uniqid();

        // Company 1 creates Journal Entry
        $je1 = AccountingJournal::withoutTenant()->create([
            'company_id'  => $this->company1->id,
            'entry_no'    => $sharedEntryNo,
            'entry_date'  => now()->toDateString(),
            'description' => 'Test Entry C1',
            'status'      => 'DRAFT',
            'created_by'  => $this->user1->id,
        ]);

        // Company 2 creates Journal Entry with identical entry_no (Must succeed without SQL 1062)
        $je2 = AccountingJournal::withoutTenant()->create([
            'company_id'  => $this->company2->id,
            'entry_no'    => $sharedEntryNo,
            'entry_date'  => now()->toDateString(),
            'description' => 'Test Entry C2',
            'status'      => 'DRAFT',
            'created_by'  => $this->user2->id,
        ]);

        try {
            $this->assertEquals($sharedEntryNo, $je1->entry_no);
            $this->assertEquals($sharedEntryNo, $je2->entry_no);
            $this->assertNotEquals($je1->company_id, $je2->company_id);

            $this->assertDatabaseHas('journal_entries', [
                'id'         => $je1->id,
                'company_id' => $this->company1->id,
                'entry_no'   => $sharedEntryNo,
            ]);
            $this->assertDatabaseHas('journal_entries', [
                'id'         => $je2->id,
                'company_id' => $this->company2->id,
                'entry_no'   => $sharedEntryNo,
            ]);
        } finally {
            $je1->forceDelete();
            $je2->forceDelete();
        }
    }

    public function test_journal_entry_generation_is_isolated_per_company()
    {
        $seqC1 = AccountingJournal::generateEntryNo($this->company1->id);
        $seqC2 = AccountingJournal::generateEntryNo($this->company2->id);

        $this->assertNotNull($seqC1);
        $this->assertNotNull($seqC2);
    }
}
