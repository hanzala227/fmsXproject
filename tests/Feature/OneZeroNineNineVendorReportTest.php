<?php

namespace Tests\Feature;

use App\Models\AccountingPayment;
use App\Models\Currency;
use App\Models\TradePartner;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OneZeroNineNineVendorReportTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected TradePartner $vendor1099;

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

        $this->vendor1099 = TradePartner::create([
            'company_id'   => $this->user->company_id,
            'name'         => 'Certified 1099 Contractor ' . uniqid(),
            'code'         => '1099-' . rand(1000, 9999),
            'type'         => 'VENDOR',
            'track_1099'   => true,
            'tax_id'       => '12-3456789',
        ]);
    }

    public function test_1099_report_scopes_by_company_and_excludes_other_tenants()
    {
        $otherVendor = TradePartner::create([
            'company_id' => 9999, // Different tenant
            'name'       => 'Other Tenant Contractor ' . uniqid(),
            'code'       => 'OTHER-' . rand(1000, 9999),
            'type'       => 'VENDOR',
            'track_1099' => true,
        ]);

        AccountingPayment::create([
            'payment_no'       => 'PAY-T1-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 1200.00,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
        ]);

        AccountingPayment::create([
            'payment_no'       => 'PAY-T2-' . uniqid(),
            'company_id'       => 9999,
            'trade_partner_id' => $otherVendor->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 5000.00,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/report/1099-report/view', [
            'fiscal_year' => now()->year,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);

        $vendorNames = collect($data['results'])->pluck('name')->toArray();
        $this->assertContains($this->vendor1099->name, $vendorNames);
        $this->assertNotContains($otherVendor->name, $vendorNames);
    }

    public function test_1099_report_only_includes_made_payments_and_excludes_received_or_cancelled()
    {
        // 1. Valid MADE payment
        AccountingPayment::create([
            'payment_no'       => 'PAY-MADE-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 800.00,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
        ]);

        // 2. Customer RECEIVED receipt (Must be excluded!)
        AccountingPayment::create([
            'payment_no'       => 'PAY-RECV-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'RECEIVED',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 2500.00,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
        ]);

        // 3. Cancelled payment (Must be excluded!)
        AccountingPayment::create([
            'payment_no'       => 'PAY-CANC-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 900.00,
            'currency_id'      => 1,
            'cancelled_at'     => now(),
            'exchange_rate'    => 1.0,
        ]);

        // 4. Voided payment (Must be excluded!)
        AccountingPayment::create([
            'payment_no'       => 'PAY-VOID-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 400.00,
            'currency_id'      => 1,
            'void_date'        => now(),
            'exchange_rate'    => 1.0,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/report/1099-report/view', [
            'fiscal_year'      => now()->year,
            'trade_partner_id' => $this->vendor1099->id,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $vendorResult = collect($data['results'])->firstWhere('partner_id', $this->vendor1099->id);

        $this->assertNotNull($vendorResult);
        // Only the $800.00 MADE active payment should be counted
        $this->assertEquals(800.00, (float) $vendorResult['total_amount']);
        $this->assertCount(1, $vendorResult['payments']);
    }

    public function test_1099_report_converts_multi_currency_payments_to_usd()
    {
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $eur = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.25]);

        // $500 USD payment
        AccountingPayment::create([
            'payment_no'       => 'PAY-USD-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 500.00,
            'currency_id'      => $usd->id,
            'exchange_rate'    => 1.0,
        ]);

        // €500 EUR payment at 1.25 ROE (€500 / 1.25 = $400 USD)
        AccountingPayment::create([
            'payment_no'       => 'PAY-EUR-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 500.00,
            'currency_id'      => $eur->id,
            'exchange_rate'    => 1.25,
        ]);

        $response = $this->actingAs($this->user)->postJson('/accounting/report/1099-report/view', [
            'fiscal_year'      => now()->year,
            'trade_partner_id' => $this->vendor1099->id,
        ]);

        $response->assertStatus(200);
        $data = $response->json();
        $vendorResult = collect($data['results'])->firstWhere('partner_id', $this->vendor1099->id);

        $this->assertNotNull($vendorResult);
        // Correct converted USD sum: $500 + ($500 / 1.25 = $400) = $900.00 USD (Not $1,000!)
        $this->assertEquals(900.00, (float) $vendorResult['total_amount']);
    }

    public function test_1099_report_excel_export_outputs_usd_csv()
    {
        AccountingPayment::create([
            'payment_no'       => 'PAY-CSV-' . uniqid(),
            'company_id'       => $this->user->company_id,
            'trade_partner_id' => $this->vendor1099->id,
            'type'             => 'MADE',
            'payment_date'     => now()->startOfYear()->toDateString(),
            'amount'           => 1500.00,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
        ]);

        $response = $this->actingAs($this->user)->get('/accounting/report/1099-report/export-excel?fiscal_year=' . now()->year);

        $response->assertStatus(200);
        $content = $response->streamedContent();

        $this->assertStringContainsString('Total Paid Amount (USD)', $content);
        $this->assertStringContainsString('GRAND TOTAL (USD)', $content);
        $this->assertStringContainsString($this->vendor1099->name, $content);
    }
}
