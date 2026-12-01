<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\TradePartner;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class FreightStatementMultiCurrencyTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;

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
    }

    public function test_freight_statement_single_currency_keeps_exact_currency_and_raw_totals()
    {
        $partner = TradePartner::create([
            'company_id' => $this->user->company_id,
            'name' => 'Single Currency Partner ' . uniqid(),
            'code' => 'SCP-' . rand(1000, 9999),
            'type' => 'CLIENT',
        ]);

        $usd = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]
        );

        // 2 USD invoices
        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $usd->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'INV-USD-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.0,
        ]);

        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $usd->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'INV-USD-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 500.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.0,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/report/freight-statement/view', [
            'as_of_date' => now()->toDateString(),
            'bill_to_id' => $partner->id,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertFalse($data['summary']['is_multi_currency']);
        $this->assertEquals('USD', $data['summary']['currency']);
        $this->assertEquals(1500.00, (float) $data['summary']['total_dr']);
        $this->assertEquals(1500.00, (float) $data['summary']['total_balance']);
    }

    public function test_freight_statement_multi_currency_converts_to_usd_base_and_avoids_raw_mixed_sum()
    {
        $partner = TradePartner::create([
            'company_id' => $this->user->company_id,
            'name' => 'Global Agent Partner ' . uniqid(),
            'code' => 'GAP-' . rand(1000, 9999),
            'type' => 'CLIENT',
        ]);

        $usd = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]
        );

        $eur = Currency::firstOrCreate(
            ['code' => 'EUR'],
            ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.25]
        );

        // 1 USD invoice of $1,000
        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $usd->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'INV-USD-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.0,
        ]);

        // 1 EUR invoice of €500 at exchange_rate 1.25 (i.e. €500 / 1.25 = $400 USD)
        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $eur->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'INV-EUR-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 500.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.25,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/report/freight-statement/view', [
            'as_of_date' => now()->toDateString(),
            'bill_to_id' => $partner->id,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertTrue($data['summary']['is_multi_currency']);
        $this->assertEquals('USD (Base Equivalent)', $data['summary']['currency']);

        // A raw numeric sum would have been 1000 + 500 = 1500 (WRONG!)
        // The correct converted USD sum is 1000 + (500 / 1.25) = 1000 + 400 = 1400.00 (CORRECT!)
        $this->assertEquals(1400.00, (float) $data['summary']['total_dr']);
        $this->assertEquals(1400.00, (float) $data['summary']['total_balance']);

        // Ensure per-currency breakdowns preserve nominal amounts
        $curTotals = collect($data['currency_totals']);
        $usdTot = $curTotals->firstWhere('currency', 'USD');
        $eurTot = $curTotals->firstWhere('currency', 'EUR');

        $this->assertNotNull($usdTot);
        $this->assertNotNull($eurTot);
        $this->assertEquals(1000.00, (float) $usdTot['dr']);
        $this->assertEquals(500.00, (float) $eurTot['dr']);
    }

    public function test_freight_statement_print_view_renders_multi_currency_summary_table()
    {
        $partner = TradePartner::create([
            'company_id' => $this->user->company_id,
            'name' => 'Print Multi-Currency Partner ' . uniqid(),
            'code' => 'PMC-' . rand(1000, 9999),
            'type' => 'CLIENT',
        ]);

        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $eur = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.25]);

        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $usd->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'PRINT-USD-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 800.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.0,
        ]);

        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $eur->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'PRINT-EUR-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 400.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.25,
        ]);

        $response = $this->actingAs($this->user)->get('/accounting/report/freight-statement/print?legacy=1&as_of_date=' . now()->toDateString() . '&bill_to_id=' . $partner->id);

        $response->assertStatus(200);
        $response->assertSee('Currency Summary (Original Currency Totals)', false);
        $response->assertSee('USD (Base Equivalent)', false);
    }

    public function test_freight_statement_export_excel_aligns_columns_and_includes_multi_currency_summary()
    {
        $partner = TradePartner::create([
            'company_id' => $this->user->company_id,
            'name' => 'Excel Multi-Currency Partner ' . uniqid(),
            'code' => 'XMC-' . rand(1000, 9999),
            'type' => 'CLIENT',
        ]);

        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $eur = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.25]);

        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $usd->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'XLS-USD-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 500.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.0,
        ]);

        Invoice::create([
            'company_id' => $this->user->company_id,
            'currency_id' => $eur->id,
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_no' => 'XLS-EUR-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 250.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'exchange_rate' => 1.25,
        ]);

        $response = $this->actingAs($this->user)->get('/accounting/report/freight-statement/export-excel?as_of_date=' . now()->toDateString() . '&bill_to_id=' . $partner->id);

        $response->assertStatus(200);
        $content = $response->streamedContent();

        // 1. Check multi-currency grand total label
        $this->assertStringContainsString('TOTAL (USD (Base Equivalent))', $content);

        // 2. Check Currency Summary section
        $this->assertStringContainsString('Currency Summary (Original Currency Totals)', $content);
        $this->assertStringContainsString('USD,500.00', $content);
        $this->assertStringContainsString('EUR,250.00', $content);

        // 3. Check converted grand total values: $500 + ($250 / 1.25 = $200) = $700.00
        $this->assertStringContainsString('700.00', $content);
    }
}
