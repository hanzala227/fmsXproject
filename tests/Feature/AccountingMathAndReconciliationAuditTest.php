<?php

namespace Tests\Feature;

use App\Models\AccountingPayment;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\TradePartner;
use App\Models\User;
use App\Services\AccountingLedgerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountingMathAndReconciliationAuditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'freightX_audit',
        ]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_seeded_freight_accounting_equations_tie_across_ledger_tb_bs_pnl_and_aging(): void
    {
        $company = Company::create(['name' => 'Math Audit Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'Admin']);
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);

        $customer = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'CUST-' . uniqid(),
            'name'       => 'Audit Importer LLC',
            'type'       => 'CLIENT',
        ]);
        $vendor = TradePartner::create([
            'company_id' => $company->id,
            'code'       => 'VEND-' . uniqid(),
            'name'       => 'Audit Carrier Line',
            'type'       => 'CARRIER',
        ]);

        $bankId = DB::table('banks')->insertGetId([
            'company_id'     => $company->id,
            'bank_name'      => 'Audit USD Bank',
            'initial_amount' => 10000.00,
            'currency'       => 'USD',
            'is_active'      => 1,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $date = now()->toDateString();

        // 1. AR Invoice: $2,000.00 + $200.00 VAT = $2,200.00
        $arInv = Invoice::create([
            'company_id'          => $company->id,
            'invoice_no'          => 'INV-AR-' . uniqid(),
            'type'                => 'AR',
            'document_type'       => 'INV',
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id'          => $customer->id,
            'currency_id'         => $usd->id,
            'exchange_rate'       => 1.0,
            'subtotal'            => 2000.00,
            'tax_total'           => 200.00,
            'total_amount'        => 2200.00,
            'total_amount_usd'    => 2200.00,
            'balance_amount'      => 700.00,
            'paid_amount'         => 1500.00,
            'invoice_date'        => $date,
            'due_date'            => $date,
        ]);
        InvoiceLine::create([
            'invoice_id'  => $arInv->id,
            'charge_code' => 'OFR',
            'description' => 'Ocean Freight',
            'amount'      => 2000.00,
        ]);

        // 2. AR Credit Note: $300.00 + $30.00 VAT = $330.00
        $arCn = Invoice::create([
            'company_id'          => $company->id,
            'invoice_no'          => 'CN-AR-' . uniqid(),
            'type'                => 'AR',
            'document_type'       => 'CN',
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id'          => $customer->id,
            'currency_id'         => $usd->id,
            'exchange_rate'       => 1.0,
            'subtotal'            => 300.00,
            'tax_total'           => 30.00,
            'total_amount'        => 330.00,
            'total_amount_usd'    => 330.00,
            'balance_amount'      => 330.00,
            'paid_amount'         => 0.00,
            'invoice_date'        => $date,
            'due_date'            => $date,
        ]);
        InvoiceLine::create([
            'invoice_id'  => $arCn->id,
            'charge_code' => 'OFR',
            'description' => 'Ocean Freight Rebate',
            'amount'      => 300.00,
        ]);

        // 3. AP Vendor Bill: $1,200.00 + $120.00 Input Tax = $1,320.00
        $apBill = Invoice::create([
            'company_id'          => $company->id,
            'invoice_no'          => 'BILL-AP-' . uniqid(),
            'type'                => 'AP',
            'document_type'       => 'INV',
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id'          => $vendor->id,
            'currency_id'         => $usd->id,
            'exchange_rate'       => 1.0,
            'subtotal'            => 1200.00,
            'tax_total'           => 120.00,
            'total_amount'        => 1320.00,
            'total_amount_usd'    => 1320.00,
            'balance_amount'      => 470.00,
            'paid_amount'         => 850.00,
            'invoice_date'        => $date,
            'due_date'            => $date,
        ]);
        InvoiceLine::create([
            'invoice_id'  => $apBill->id,
            'charge_code' => 'OFR',
            'description' => 'Carrier Freight Cost',
            'amount'      => 1200.00,
        ]);

        // 4. Customer Receipt: $1,500.00 cash to Bank
        AccountingPayment::create([
            'company_id'       => $company->id,
            'payment_no'       => 'REC-' . uniqid(),
            'invoice_id'       => $arInv->id,
            'trade_partner_id' => $customer->id,
            'currency_id'      => $usd->id,
            'exchange_rate'    => 1.0,
            'amount'           => 1500.00,
            'amount_usd'       => 1500.00,
            'tds_tax'          => 0.00,
            'discount'         => 0.00,
            'payment_date'     => $date,
            'payment_method'   => 'Bank Transfer',
            'bank_id'          => $bankId,
            'bank_name'        => 'Audit USD Bank',
            'type'             => 'RECEIVED',
        ]);

        // 5. Vendor Payment: $800.00 cash + $50.00 TDS = $850.00 settled
        AccountingPayment::create([
            'company_id'       => $company->id,
            'payment_no'       => 'PAY-' . uniqid(),
            'invoice_id'       => $apBill->id,
            'trade_partner_id' => $vendor->id,
            'currency_id'      => $usd->id,
            'exchange_rate'    => 1.0,
            'amount'           => 800.00,
            'amount_usd'       => 800.00,
            'tds_tax'          => 50.00,
            'discount'         => 0.00,
            'payment_date'     => $date,
            'payment_method'   => 'Bank Transfer',
            'bank_id'          => $bankId,
            'bank_name'        => 'Audit USD Bank',
            'type'             => 'MADE',
        ]);

        $this->actingAs($user);

        // A. Verify Master Ledger Equations
        $ledger = app(AccountingLedgerService::class)->getLedgerBalances($company->id, $date, now()->startOfYear()->toDateString());

        $this->assertTrue($ledger['is_balanced'], 'Balance Sheet out of balance! Variance: ' . $ledger['variance']);
        $this->assertEquals(0.00, $ledger['variance']);
        $this->assertEquals(10700.00, $ledger['cash_total_usd']);      // 10000 + 1500 - 800
        $this->assertEquals(370.00, $ledger['ar_account']['closing_balance']); // 2200 - 330 - 1500
        $this->assertEquals(470.00, $ledger['ap_account']['closing_balance']); // 1320 - 850
        $this->assertEquals(170.00, $ledger['vat_payable_account']['closing_balance']); // 200 - 30
        $this->assertEquals(120.00, $ledger['tds_rec_account']['closing_balance']);     // Input tax 120
        $this->assertEquals(50.00, $ledger['tds_pay_account']['closing_balance']);      // TDS 50
        $this->assertEquals(1700.00, $ledger['total_revenue_usd']);   // 2000 - 300
        $this->assertEquals(1200.00, $ledger['total_expenses_usd']);  // 1200
        $this->assertEquals(500.00, $ledger['net_income_usd']);       // 1700 - 1200

        // B. Verify Trial Balance HTTP endpoint Debits == Credits
        $tbRes = $this->postJson(route('accounting.report.trial-balance.view'), [
            'period_from' => now()->startOfYear()->toDateString(),
            'period_to'   => $date,
        ]);
        $tbRes->assertStatus(200);
        $tbSummary = $tbRes->json('summary');
        $this->assertEquals($tbSummary['total_debit'], $tbSummary['total_credit'], 'Trial Balance period Debits != Credits');
        $this->assertEquals($tbSummary['total_closing_debit'], $tbSummary['total_closing_credit'], 'Trial Balance closing Debits != Credits');

        // C. Verify Balance Sheet HTTP endpoint
        $bsRes = $this->postJson(route('accounting.report.balance-sheet.view'), ['as_of_date' => $date]);
        $bsRes->assertStatus(200);
        $this->assertEquals($bsRes->json('summary.total_assets'), $bsRes->json('summary.total_liabilities_and_equity'));

        // D. Verify Income Statement HTTP endpoint
        $isRes = $this->postJson(route('accounting.report.income-statement.view'), [
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date'   => $date,
        ]);
        $isRes->assertStatus(200);
        $this->assertEquals(1700.00, (float) $isRes->json('total_revenue'));
        $this->assertEquals(1200.00, (float) $isRes->json('total_expenses'));
        $this->assertEquals(500.00, (float) $isRes->json('net_income'));

        // E. Verify AR/AP Aging HTTP endpoint
        $agRes = $this->postJson(route('accounting.report.aging-report.view'), [
            'as_of_date' => $date,
            'aging_type' => 'ar,ap',
        ]);
        $agRes->assertStatus(200);

        // F. Verify Revenue & Cost Report (all = AR + AP)
        $rcRes = $this->postJson(route('accounting.report.revenue-cost.view'), [
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date'   => $date,
            'type'       => 'all',
        ]);
        $rcRes->assertStatus(200);

        // G. Verify Freight Statement
        $fsRes = $this->postJson(route('accounting.report.freight-statement.view'), [
            'as_of_date' => $date,
        ]);
        $fsRes->assertStatus(200);

        // H. Verify Agent Local Statement
        $alsRes = $this->postJson(route('accounting.report.agent-local-statement.view'), [
            'as_of_date' => $date,
        ]);
        $alsRes->assertStatus(200);

        // I. Compare Operational ReportController output on same seeded data (CN properly subtracted: 2200 - 330 = 1870)
        $vpRes = $this->getJson('/report/volume-profit/data');
        $vpRes->assertStatus(200);
        $this->assertEquals(1870.00, (float) $vpRes->json('summary.total_revenue'));
        $this->assertEquals(1320.00, (float) $vpRes->json('summary.total_cost'));

        // J. Cross-tenant JournalEntryController::approve() IDOR must return 404
        $otherCo = Company::create(['name' => 'Other Audit Co ' . uniqid(), 'status' => 'active']);
        $otherAdmin = User::factory()->create(['company_id' => $otherCo->id, 'role' => 'Admin']);
        $draftJournal = \App\Models\AccountingJournal::create([
            'company_id'  => $company->id,
            'entry_no'    => 'JE-IDOR-' . uniqid(),
            'entry_date'  => $date,
            'description' => 'Tenant A Draft',
            'status'      => 'DRAFT',
            'created_by'  => $user->id,
        ]);
        $this->actingAs($otherAdmin)
            ->postJson(route('accounting.journal.approve', $draftJournal->id))
            ->assertStatus(404);
    }
}
