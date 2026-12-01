<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TradePartner;
use App\Models\Invoice;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\AccountingJournal;
use App\Models\AccountingPayment;
use Illuminate\Support\Facades\DB;

class CrossCurrencyAndRealizedFxTest extends TestCase
{
    protected $company;
    protected $user;
    protected $partner;
    protected $usdCurrency;
    protected $pkrCurrency;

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

        $this->company = Company::firstOrCreate(
            ['subdomain' => 'fx-test-corp'],
            ['name' => 'FX Test Corporation', 'status' => 'active', 'is_active' => true]
        );

        $this->user = User::firstOrCreate(
            ['email' => 'fx_accountant@test.com'],
            [
                'name' => 'FX Accountant',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->user->company_id = $this->company->id;
        $this->user->status = 'Enable';
        $this->user->save();

        $this->partner = TradePartner::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'FX-PART-1'],
            [
                'name' => 'Trans-Oceanic Freight Customer',
                'type' => 'CUSTOMER',
                'status' => 'BUSINESS',
            ]
        );

        $this->usdCurrency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.000000]);
        $this->pkrCurrency = Currency::firstOrCreate(['code' => 'PKR'], ['name' => 'Pakistani Rupee', 'symbol' => '₨', 'exchange_rate' => 278.500000]);

        GlAccount::firstOrCreate(['code' => '10102'], ['name' => 'ACCOUNTS RECEIVABLE - TRADE', 'type' => 'ASSET', 'is_active' => true]);
        GlAccount::firstOrCreate(['code' => '40800'], ['name' => 'REALIZED FX GAIN', 'type' => 'REVENUE', 'is_active' => true]);
        GlAccount::firstOrCreate(['code' => '50800'], ['name' => 'REALIZED FX LOSS', 'type' => 'EXPENSE', 'is_active' => true]);
    }

    public function test_cross_currency_settlement_and_automated_realized_fx_gain_posting()
    {
        $unique = uniqid();

        // 1. Create USD-denominated AR invoice for $1,000 booked at rate 275.00 PKR/USD
        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_no' => 'INV-USD-' . $unique,
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'total_amount' => 1000.00,
            'total_amount_usd' => 1000.00,
            'balance_amount' => 1000.00,
            'paid_amount' => 0.00,
            'exchange_rate' => 275.000000,
            'invoice_date' => now()->subMonth()->toDateString(),
        ]);

        // 2. Settle the $1,000 USD invoice using PKR bank receipt of 278,500 PKR at rate 278.50 PKR/USD
        $bankName = 'Standard Chartered Bank ' . $unique;
        $bankId = DB::table('banks')->insertGetId([
            'company_id' => $this->company->id,
            'bank_name' => $bankName,
            'initial_amount' => 10000000.00,
            'currency' => 'PKR',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'payment_no' => 'PAY-PKR-' . $unique,
            'invoice_id' => $invoice->id,
            'trade_partner_id' => $this->partner->id,
            'currency_id' => $this->pkrCurrency->id,
            'exchange_rate' => 278.500000,
            'amount' => 278500.00,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Bank Transfer',
            'bank_name' => $bankName,
            'bank_id' => $bankId,
            'reference_no' => 'REF-BANK-' . $unique,
            'type' => 'RECEIVED',
        ];

        $response = $this->actingAs($this->user)->postJson(route('accounting.payment.store'), $payload);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        // 3. Verify cross-currency settlement cleared the invoice balance cleanly
        $freshInvoice = $invoice->fresh();
        $this->assertEquals(0.00, (float) $freshInvoice->balance_amount);
        $this->assertEquals(1000.00, (float) $freshInvoice->paid_amount);
        $this->assertEquals('PAID', strtoupper($freshInvoice->status));

        // 4. Verify automated Realized FX Gain GL Journal Entry was created
        $fxJournal = AccountingJournal::where('company_id', $this->company->id)
            ->where('entry_type', 'FX_ADJUSTMENT')
            ->where('description', 'like', "%{$invoice->invoice_no}%")
            ->with('lines')
            ->first();

        $this->assertNotNull($fxJournal, 'Realized FX Journal Entry was not created.');
        $this->assertEquals('POSTED', $fxJournal->status);
        $this->assertCount(2, $fxJournal->lines);

        // Variance: 1000 USD * (278.50 - 275.00) = 3500.00 PKR
        $expectedGain = 3500.00;
        $totalDebit = $fxJournal->lines->sum('local_debit');
        $totalCredit = $fxJournal->lines->sum('local_credit');

        $this->assertEquals($expectedGain, (float) $totalDebit);
        $this->assertEquals($expectedGain, (float) $totalCredit);
        $this->assertEquals(0.00, round($totalDebit - $totalCredit, 2), 'GL Journal is out of balance!');
    }

    public function test_cross_currency_ap_settlement_and_automated_realized_fx_loss_posting()
    {
        $unique = uniqid();

        // 1. Create USD-denominated AP bill for $500 booked at rate 275.00 PKR/USD
        $bill = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_no' => 'BILL-USD-' . $unique,
            'type' => 'AP',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'total_amount' => 500.00,
            'total_amount_usd' => 500.00,
            'balance_amount' => 500.00,
            'paid_amount' => 0.00,
            'exchange_rate' => 275.000000,
            'invoice_date' => now()->subMonth()->toDateString(),
        ]);

        $bankName = 'Meezan Bank AP ' . $unique;
        $bankId = DB::table('banks')->insertGetId([
            'company_id' => $this->company->id,
            'bank_name' => $bankName,
            'initial_amount' => 10000000.00,
            'currency' => 'PKR',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Pay the $500 AP bill using PKR 140,000 at rate 280.00 PKR/USD
        $payload = [
            'payment_no' => 'PAY-AP-PKR-' . $unique,
            'invoice_id' => $bill->id,
            'trade_partner_id' => $this->partner->id,
            'currency_id' => $this->pkrCurrency->id,
            'exchange_rate' => 280.000000,
            'amount' => 140000.00,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Bank Transfer',
            'bank_name' => $bankName,
            'bank_id' => $bankId,
            'reference_no' => 'REF-AP-BANK-' . $unique,
            'type' => 'MADE',
        ];

        $response = $this->actingAs($this->user)->postJson(route('accounting.payment.store'), $payload);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        // 3. Verify AP invoice is fully paid
        $freshBill = $bill->fresh();
        $this->assertEquals(0.00, (float) $freshBill->balance_amount);
        $this->assertEquals(500.00, (float) $freshBill->paid_amount);
        $this->assertEquals('PAID', strtoupper($freshBill->status));

        // 4. Verify automated Realized FX Loss GL Journal Entry was created
        $fxJournal = AccountingJournal::where('company_id', $this->company->id)
            ->where('entry_type', 'FX_ADJUSTMENT')
            ->where('description', 'like', "%{$bill->invoice_no}%")
            ->with('lines')
            ->first();

        $this->assertNotNull($fxJournal, 'Realized FX Loss Journal Entry was not created.');
        $this->assertEquals('POSTED', $fxJournal->status);
        $this->assertCount(2, $fxJournal->lines);

        // Variance: 500 USD * (280.00 - 275.00) = 2500.00 PKR loss
        $expectedLoss = 2500.00;
        $totalDebit = $fxJournal->lines->sum('local_debit');
        $totalCredit = $fxJournal->lines->sum('local_credit');

        $this->assertEquals($expectedLoss, (float) $totalDebit);
        $this->assertEquals($expectedLoss, (float) $totalCredit);
        $this->assertEquals(0.00, round($totalDebit - $totalCredit, 2), 'GL Journal is out of balance!');
    }
}
