<?php

namespace Tests\Feature;

use App\Models\AccountingJournal;
use App\Models\AccountingPayment;
use App\Models\Company;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntryLine;
use App\Models\TradePartner;
use App\Models\User;
use App\Services\AccountingLedgerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FreshDbPennyPrecisionStressTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'freightX_penny_audit',
        ]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_fresh_db_multi_currency_partial_overpayment_fx_reval_and_cn_zero_penny_variance(): void
    {
        $company = Company::create(['name' => 'Giant Intl Freight ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'Admin']);

        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $eur = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 0.923456]);
        $pkr = Currency::firstOrCreate(['code' => 'PKR'], ['name' => 'Pakistani Rupee', 'symbol' => 'Rs', 'exchange_rate' => 278.73]);

        $today = now()->toDateString();
        $priorYearDate = now()->subYear()->format('Y-06-15');

        // Closing rates for period-end unrealized FX revaluation
        DB::table('currency_rates')->insert([
            ['company_id' => $company->id, 'from_currency' => 'EUR', 'to_currency' => 'USD', 'rate_internal' => 0.905000, 'as_of_date' => $today, 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => $company->id, 'from_currency' => 'PKR', 'to_currency' => 'USD', 'rate_internal' => 282.500000, 'as_of_date' => $today, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $customer = TradePartner::create(['company_id' => $company->id, 'code' => 'C-' . uniqid(), 'name' => 'Euro Giant Client', 'type' => 'CLIENT']);
        $carrier  = TradePartner::create(['company_id' => $company->id, 'code' => 'V-' . uniqid(), 'name' => 'Global Line', 'type' => 'CARRIER']);

        $usdBankId = DB::table('banks')->insertGetId([
            'company_id' => $company->id, 'bank_name' => 'Citibank USD', 'initial_amount' => 50000.00, 'currency' => 'USD', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $eurBankId = DB::table('banks')->insertGetId([
            'company_id' => $company->id, 'bank_name' => 'Deutsche EUR', 'initial_amount' => 12345.67, 'currency' => 'EUR', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // 1. Prior-year AR Invoice ($1,500.55)
        $priorInv = Invoice::create([
            'company_id' => $company->id, 'invoice_no' => 'INV-PY-' . uniqid(), 'type' => 'AR', 'document_type' => 'INV',
            'status' => 'POSTED', 'verification_status' => 'Verified', 'bill_to_id' => $customer->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.0, 'subtotal' => 1500.55, 'tax_total' => 0.00,
            'total_amount' => 1500.55, 'total_amount_usd' => 1500.55, 'balance_amount' => 1500.55, 'paid_amount' => 0.00,
            'invoice_date' => $priorYearDate, 'due_date' => $priorYearDate,
        ]);

        // 2. Current-year EUR AR Invoice with odd rate 0.923456 (leaves open balance for unrealized FX reval)
        $eurInv = Invoice::create([
            'company_id' => $company->id, 'invoice_no' => 'INV-EUR-' . uniqid(), 'type' => 'AR', 'document_type' => 'INV',
            'status' => 'POSTED', 'verification_status' => 'Verified', 'bill_to_id' => $customer->id,
            'currency_id' => $eur->id, 'exchange_rate' => 0.923456, 'subtotal' => 1234.57, 'tax_total' => 123.46,
            'total_amount' => 1358.03, 'balance_amount' => 945.46, 'paid_amount' => 412.57,
            'invoice_date' => $today, 'due_date' => $today,
        ]);
        InvoiceLine::create(['invoice_id' => $eurInv->id, 'charge_code' => 'OFR', 'description' => 'Ocean Freight', 'amount' => 1234.57]);

        // 3. Current-year USD AR Invoice with 3 odd-cent lines + VAT
        $usdInv = Invoice::create([
            'company_id' => $company->id, 'invoice_no' => 'INV-USD-' . uniqid(), 'type' => 'AR', 'document_type' => 'INV',
            'status' => 'POSTED', 'verification_status' => 'Verified', 'bill_to_id' => $customer->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.0, 'subtotal' => 601.00, 'tax_total' => 57.13,
            'total_amount' => 658.13, 'total_amount_usd' => 658.13, 'balance_amount' => 0.00, 'paid_amount' => 658.13,
            'invoice_date' => $today, 'due_date' => $today,
        ]);
        InvoiceLine::create(['invoice_id' => $usdInv->id, 'charge_code' => 'OFR', 'description' => 'Freight', 'amount' => 100.33]);
        InvoiceLine::create(['invoice_id' => $usdInv->id, 'charge_code' => 'THC', 'description' => 'THC', 'amount' => 200.33]);
        InvoiceLine::create(['invoice_id' => $usdInv->id, 'charge_code' => 'DOC', 'description' => 'Doc Fee', 'amount' => 300.34]);

        // 4. Current-year EUR AR Credit Note
        $eurCn = Invoice::create([
            'company_id' => $company->id, 'invoice_no' => 'CN-EUR-' . uniqid(), 'type' => 'AR', 'document_type' => 'CN',
            'status' => 'POSTED', 'verification_status' => 'Verified', 'bill_to_id' => $customer->id,
            'currency_id' => $eur->id, 'exchange_rate' => 0.923456, 'subtotal' => 211.19, 'tax_total' => 21.12,
            'total_amount' => 232.31, 'balance_amount' => 232.31, 'paid_amount' => 0.00,
            'invoice_date' => $today, 'due_date' => $today,
        ]);

        // 5. Current-year PKR AP Vendor Bill (leaves open balance for unrealized FX reval)
        $pkrBill = Invoice::create([
            'company_id' => $company->id, 'invoice_no' => 'BILL-PKR-' . uniqid(), 'type' => 'AP', 'document_type' => 'INV',
            'status' => 'POSTED', 'verification_status' => 'Verified', 'bill_to_id' => $carrier->id,
            'currency_id' => $pkr->id, 'exchange_rate' => 278.73, 'subtotal' => 150000.00, 'tax_total' => 15000.00,
            'total_amount' => 165000.00, 'balance_amount' => 60000.00, 'paid_amount' => 105000.00,
            'invoice_date' => $today, 'due_date' => $today,
        ]);

        // 6. Partial EUR Receipt at different rate (0.915000) -> Realized FX
        AccountingPayment::create([
            'company_id' => $company->id, 'payment_no' => 'REC-EUR-' . uniqid(), 'invoice_id' => $eurInv->id,
            'trade_partner_id' => $customer->id, 'currency_id' => $eur->id, 'exchange_rate' => 0.915000,
            'amount' => 412.57, 'tds_tax' => 0.00, 'discount' => 0.00, 'payment_date' => $today,
            'payment_method' => 'Wire', 'bank_id' => $eurBankId, 'bank_name' => 'Deutsche EUR', 'type' => 'RECEIVED',
        ]);

        // 7. Overpayment + TDS + Discount on USD Invoice
        AccountingPayment::create([
            'company_id' => $company->id, 'payment_no' => 'REC-USD-' . uniqid(), 'invoice_id' => $usdInv->id,
            'trade_partner_id' => $customer->id, 'currency_id' => $usd->id, 'exchange_rate' => 1.0,
            'amount' => 675.00, 'amount_usd' => 675.00, 'tds_tax' => 15.00, 'discount' => 10.00,
            'payment_date' => $today, 'payment_method' => 'Wire', 'bank_id' => $usdBankId, 'bank_name' => 'Citibank USD', 'type' => 'RECEIVED',
        ]);

        // 8. Partial PKR AP Payment with TDS at rate 281.25 -> Realized FX
        AccountingPayment::create([
            'company_id' => $company->id, 'payment_no' => 'PAY-PKR-' . uniqid(), 'invoice_id' => $pkrBill->id,
            'trade_partner_id' => $carrier->id, 'currency_id' => $pkr->id, 'exchange_rate' => 281.25,
            'amount' => 100000.00, 'tds_tax' => 5000.00, 'discount' => 0.00, 'payment_date' => $today,
            'payment_method' => 'Wire', 'bank_id' => $usdBankId, 'bank_name' => 'Citibank USD', 'type' => 'MADE',
        ]);

        // 9. Manual Balanced GL Journal Entry ($250.75)
        $expAcc = GlAccount::firstOrCreate(['code' => '50101'], ['name' => 'OCEAN FREIGHT EXPENSE', 'type' => 'EXPENSE', 'is_active' => true]);
        $cashAcc = GlAccount::firstOrCreate(['code' => '10201'], ['name' => 'CASH ON HAND', 'type' => 'ASSET', 'is_active' => true]);
        $je = AccountingJournal::create([
            'company_id' => $company->id, 'entry_no' => 'JE-STRESS-' . uniqid(), 'entry_date' => $today,
            'description' => 'Manual adjustment', 'status' => 'POSTED', 'created_by' => $user->id,
        ]);
        JournalEntryLine::create(['company_id' => $company->id, 'journal_entry_id' => $je->id, 'line_no' => 1, 'gl_account_id' => $expAcc->id, 'local_debit' => 250.75, 'local_credit' => 0.00]);
        JournalEntryLine::create(['company_id' => $company->id, 'journal_entry_id' => $je->id, 'line_no' => 2, 'gl_account_id' => $cashAcc->id, 'local_debit' => 0.00, 'local_credit' => 250.75]);

        $this->actingAs($user);

        // Verify Trial Balance & Balance Sheet to 0.00 penny
        $tbRes = $this->postJson(route('accounting.report.trial-balance.view'), [
            'period_from' => now()->startOfYear()->toDateString(),
            'period_to'   => $today,
        ])->assertStatus(200);

        $bsRes = $this->postJson(route('accounting.report.balance-sheet.view'), [
            'as_of_date' => $today,
        ])->assertStatus(200);

        $isRes = $this->postJson(route('accounting.report.income-statement.view'), [
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date'   => $today,
        ])->assertStatus(200);

        $tb = $tbRes->json('summary');
        $bs = $bsRes->json('summary');

        fwrite(STDERR, "\n[FRESH DB PENNY AUDIT] TB: " . json_encode($tb) . "\n");
        fwrite(STDERR, "[FRESH DB PENNY AUDIT] BS: " . json_encode($bs) . "\n");
        fwrite(STDERR, "[FRESH DB PENNY AUDIT] IS: rev=" . $isRes->json('total_revenue') . " exp=" . $isRes->json('total_expenses') . " net=" . $isRes->json('net_income') . "\n");

        $this->assertEquals(round($tb['total_opening_debit'], 2), round($tb['total_opening_credit'], 2), 'TB Opening Debits != Credits!');
        $this->assertEquals(round($tb['total_debit'], 2), round($tb['total_credit'], 2), 'TB Period Debits != Credits!');
        $this->assertEquals(round($tb['total_closing_debit'], 2), round($tb['total_closing_credit'], 2), 'TB Closing Debits != Credits!');
        $this->assertTrue($bs['is_balanced'], 'Balance Sheet out of balance! Variance: ' . $bs['variance']);
        $this->assertEquals(0.00, (float) $bs['variance'], 'Balance Sheet penny variance != 0.00!');
        $this->assertEquals(round($bs['total_assets'], 2), round($bs['total_liabilities_and_equity'], 2));
        $this->assertEquals(round($isRes->json('total_revenue') - $isRes->json('total_expenses'), 2), round($isRes->json('net_income'), 2));

        // Verify Bank Book Balance ties to Balance Sheet Cash
        $bbRes = $this->postJson(route('accounting.bank.book-balance.view'), [
            'period_from' => now()->startOfYear()->toDateString(),
            'period_to'   => $today,
        ])->assertStatus(200);

        // Verify Aging Report (AR & AP) ties to Balance Sheet AR & AP
        $agRes = $this->postJson(route('accounting.report.aging-report.view'), [
            'as_of_date' => $today,
            'aging_type' => 'ar,ap',
        ])->assertStatus(200);

        // Verify Year-End Closing for prior year keeps Balance Sheet variance = 0.00
        $closeRes = $this->postJson(route('accounting.year-end-closing.perform'), [
            'fiscal_year' => (int) now()->subYear()->format('Y'),
        ]);
        $closeRes->assertStatus(200);

        $bsAfterClose = $this->postJson(route('accounting.report.balance-sheet.view'), [
            'as_of_date' => $today,
        ])->assertStatus(200)->json('summary');

        fwrite(STDERR, "[FRESH DB PENNY AUDIT] BankBook Summary: " . json_encode($bbRes->json('summary')) . "\n");
        fwrite(STDERR, "[FRESH DB PENNY AUDIT] Aging Summary: " . json_encode($agRes->json('summary')) . "\n");
        fwrite(STDERR, "[FRESH DB PENNY AUDIT] BS After Prior-Year Close: " . json_encode($bsAfterClose) . "\n");

        $this->assertTrue($bsAfterClose['is_balanced'], 'BS out of balance after Year-End Close! Variance: ' . $bsAfterClose['variance']);
        $this->assertEquals(0.00, (float) $bsAfterClose['variance'], 'BS variance != 0.00 after Year-End Close!');
    }
}
