<?php

namespace Tests\Feature;

use App\Models\AccountingPayment;
use App\Models\Currency;
use App\Models\TradePartner;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BankOutstandingMultiCurrencyTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected TradePartner $partner;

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

        $this->user = User::first() ?? User::factory()->create(['company_id' => 1]);
        $this->actingAs($this->user);

        $this->partner = TradePartner::firstOrCreate(
            ['code' => 'BOMC-PARTNER'],
            ['company_id' => $this->user->company_id, 'name' => 'Bank Outstanding Test Partner', 'type' => 'CLIENT']
        );
    }

    public function test_bank_outstanding_single_currency_keeps_exact_currency_and_raw_totals()
    {
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $bankName = 'Test Chase USD ' . uniqid();

        // 1 received USD check of $1000, 1 paid USD check of $200
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 1000.00,
            'currency_id' => $usd->id,
            'bank_name' => $bankName,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.0,
        ]);

        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'MADE',
            'payment_date' => now()->toDateString(),
            'amount' => 200.00,
            'currency_id' => $usd->id,
            'bank_name' => $bankName,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.0,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/bank/outstanding/view', [
            'as_of_date' => now()->toDateString(),
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);

        $row = collect($data['rows'])->firstWhere('bank_name', $bankName);
        $this->assertNotNull($row);
        $this->assertEquals(1000.00, (float) $row['check_received']);
        $this->assertEquals(200.00, (float) $row['check_paid']);
        $this->assertEquals(800.00, (float) $row['total']);
        $this->assertEquals('USD', $row['currency']);
    }

    public function test_bank_outstanding_multi_currency_converts_to_usd_base_and_provides_breakdown()
    {
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $eur = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.25]);

        $usdBank = 'Bank of America USD ' . uniqid();
        $eurBank = 'Deutsche Bank EUR ' . uniqid();

        // 1 USD check received: $1,000
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 1000.00,
            'currency_id' => $usd->id,
            'bank_name' => $usdBank,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.0,
        ]);

        // 1 EUR check received: €500 at 1.25 ROE (€500 / 1.25 = $400 USD)
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 500.00,
            'currency_id' => $eur->id,
            'bank_name' => $eurBank,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.25,
        ]);

        // 1 EUR check paid: €125 at 1.25 ROE (€125 / 1.25 = $100 USD)
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'MADE',
            'payment_date' => now()->toDateString(),
            'amount' => 125.00,
            'currency_id' => $eur->id,
            'bank_name' => $eurBank,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.25,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/bank/outstanding/view', [
            'as_of_date' => now()->toDateString(),
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertTrue($data['totals']['is_multi_currency']);
        $this->assertEquals('USD (Base Equivalent)', $data['totals']['currency']);

        // Check converted USD totals:
        // USD received ($1,000) + EUR received (€500 / 1.25 = $400) = $1,400 USD
        // EUR paid (€125 / 1.25 = $100) = $100 USD
        // Net total: $1,400 - $100 = $1,300 USD
        $this->assertGreaterThanOrEqual(1400.00, (float) $data['totals']['check_received']);
        $this->assertGreaterThanOrEqual(100.00, (float) $data['totals']['check_paid']);

        // Check individual bank row
        $row = collect($data['rows'])->firstWhere('bank_name', $eurBank);
        $this->assertNotNull($row);
        $this->assertEquals(500.00, (float) $row['check_received']);
        $this->assertEquals(125.00, (float) $row['check_paid']);
        $this->assertEquals(375.00, (float) $row['total']);

        // Check per-currency totals
        $curTotals = collect($data['currency_totals']);
        $eurCur = $curTotals->firstWhere('currency', 'EUR');
        $this->assertNotNull($eurCur);
        $this->assertGreaterThanOrEqual(500.00, (float) $eurCur['check_received']);
        $this->assertGreaterThanOrEqual(125.00, (float) $eurCur['check_paid']);
        $this->assertGreaterThanOrEqual(375.00, (float) $eurCur['total']);
    }

    public function test_bank_outstanding_excludes_cancelled_and_voided_payments()
    {
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $bankName = 'Excluded Bank ' . uniqid();

        // Active check
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 700.00,
            'currency_id' => $usd->id,
            'bank_name' => $bankName,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.0,
        ]);

        // Cancelled check (must be excluded)
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 999.00,
            'currency_id' => $usd->id,
            'bank_name' => $bankName,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => now(),
            'exchange_rate' => 1.0,
        ]);

        // Voided check (must be excluded)
        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 888.00,
            'currency_id' => $usd->id,
            'bank_name' => $bankName,
            'clear_date' => null,
            'void_date' => now(),
            'cancelled_at' => null,
            'exchange_rate' => 1.0,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/bank/outstanding/view', [
            'as_of_date' => now()->toDateString(),
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $row = collect($data['rows'])->firstWhere('bank_name', $bankName);
        $this->assertNotNull($row);
        // Only the 700.00 active check must be counted, NOT the 999 or 888
        $this->assertEquals(700.00, (float) $row['check_received']);
    }

    public function test_bank_outstanding_print_and_excel_export_multi_currency()
    {
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $eur = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.25]);

        $usdBank = 'Export USD Bank ' . uniqid();
        $eurBank = 'Export EUR Bank ' . uniqid();

        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 600.00,
            'currency_id' => $usd->id,
            'bank_name' => $usdBank,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.0,
        ]);

        AccountingPayment::create([
            'payment_no' => 'PAY-' . uniqid(),
            'company_id' => $this->user->company_id,
            'trade_partner_id' => $this->partner->id,
            'type' => 'RECEIVED',
            'payment_date' => now()->toDateString(),
            'amount' => 250.00,
            'currency_id' => $eur->id,
            'bank_name' => $eurBank,
            'clear_date' => null,
            'void_date' => null,
            'cancelled_at' => null,
            'exchange_rate' => 1.25,
        ]);

        // Print view
        $printRes = $this->actingAs($this->user)->get('/accounting/bank/outstanding/print?as_of_date=' . now()->toDateString());
        $printRes->assertStatus(200);
        $printRes->assertSee('Currency Summary (Original Currency Totals)', false);
        $printRes->assertSee('USD (Base Equivalent)', false);

        // Excel export
        $excelRes = $this->actingAs($this->user)->get('/accounting/bank/outstanding/export-excel?as_of_date=' . now()->toDateString());
        $excelRes->assertStatus(200);
        $csvContent = $excelRes->streamedContent();
        $this->assertStringContainsString('Currency Summary (Original Currency Totals)', $csvContent);
        $this->assertStringContainsString('USD (Base Equivalent)', $csvContent);
        $this->assertStringContainsString('EUR,250.00', $csvContent);
    }
}
