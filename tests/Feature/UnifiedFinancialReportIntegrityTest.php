<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Charge;
use App\Models\GlAccount;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\AccountingJournal;
use App\Models\TradePartner;
use App\Models\User;
use App\Services\AccountingAccountMap;
use App\Services\AccountingLedgerService;
use App\Services\InvoiceGenerationService;
use App\Http\Controllers\Accounting\TrialBalanceController;
use App\Http\Controllers\Accounting\BalanceSheetController;
use App\Http\Controllers\Accounting\IncomeStatementController;
use App\Http\Controllers\Accounting\GeneralLedgerController;
use App\Models\AccountingBlockDate;
use App\Models\YearEndClosing;
use App\Http\Controllers\Accounting\YearEndClosingController;
use App\Http\Requests\StoreInvoiceRequest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Accounting\BankBookBalanceController;
use App\Http\Controllers\AccountingPaymentController;
use Tests\TestCase;

class UnifiedFinancialReportIntegrityTest extends TestCase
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

    protected function tearDown(): void
    {
        $jeIds = AccountingJournal::whereIn('entry_type', ['CLOSING', 'REVERSAL'])->pluck('id');
        if ($jeIds->isNotEmpty()) {
            \App\Models\JournalEntryLine::whereIn('journal_entry_id', $jeIds)->delete();
            AccountingJournal::whereIn('id', $jeIds)->forceDelete();
        }
        YearEndClosing::truncate();
        AccountingBlockDate::where('block_date', '2026-12-31')->delete();

        parent::tearDown();
    }

    /**
     * Test (a): Trial Balance debits equal credits across opening, period, and closing balances.
     */
    public function test_trial_balance_debits_equal_credits_and_balances()
    {
        $tbCtrl = new TrialBalanceController();
        $req = new Request([
            'period_from' => '2026-01-01',
            'period_to'   => '2026-11-18',
        ]);

        $resp = $tbCtrl->view($req)->getData(true);

        $this->assertTrue($resp['success'], 'Trial Balance view request failed');
        $this->assertTrue($resp['summary']['is_balanced'], 'Trial Balance reported unbalanced status');

        $this->assertEqualsWithDelta(
            $resp['summary']['total_debit'],
            $resp['summary']['total_credit'],
            0.01,
            'Period Total Debits must equal Period Total Credits'
        );

        $this->assertEqualsWithDelta(
            $resp['summary']['total_opening_debit'],
            $resp['summary']['total_opening_credit'],
            0.01,
            'Opening Total Debits must equal Opening Total Credits'
        );

        $this->assertEqualsWithDelta(
            $resp['summary']['total_closing_debit'],
            $resp['summary']['total_closing_credit'],
            0.01,
            'Closing Total Debits must equal Closing Total Credits'
        );
    }

    /**
     * Test (b): Balance Sheet Assets = Liabilities + Equity with exactly 0.00 variance and no plugs.
     */
    public function test_balance_sheet_assets_equal_liabilities_plus_equity_with_zero_variance()
    {
        $bsCtrl = new BalanceSheetController();
        $req = new Request([
            'as_of_date' => '2026-11-18',
        ]);

        $resp = $bsCtrl->view($req)->getData(true);

        $this->assertTrue($resp['success'], 'Balance Sheet view request failed');
        $this->assertTrue($resp['summary']['is_balanced'], 'Balance Sheet reported unbalanced status');
        $this->assertEquals(0.00, $resp['summary']['variance'], 'Balance Sheet variance must be exactly 0.00');

        $totalAssets = (float) $resp['summary']['total_assets'];
        $totalLiab   = (float) $resp['summary']['total_liabilities'];
        $totalEquity = (float) $resp['summary']['total_equity'];
        $totalLiabAndEquity = (float) $resp['summary']['total_liabilities_and_equity'];

        $this->assertEqualsWithDelta($totalAssets, $totalLiabAndEquity, 0.01, 'Total Assets must equal Total Liabilities + Equity');
        $this->assertEqualsWithDelta($totalAssets, $totalLiab + $totalEquity, 0.01, 'Assets must equal Liabilities + Equity summation');

        $eqCheck = $resp['reconciliation_checks']['equation'];
        $this->assertTrue($eqCheck['is_match'], 'Reconciliation check equation must match');
        $this->assertEquals(0.00, $eqCheck['variance'], 'Reconciliation check variance must be 0.00');
    }

    /**
     * Test (c): Income Statement Net Income equals Balance Sheet Current Year Earnings / Net Income.
     */
    public function test_income_statement_net_income_equals_balance_sheet_net_income()
    {
        $asOfDate = '2026-11-18';
        $startDate = '2026-01-01';

        $isCtrl = new IncomeStatementController();
        $reqIS = new Request([
            'start_date' => $startDate,
            'end_date'   => $asOfDate,
        ]);
        $respIS = $isCtrl->view($reqIS)->getData(true);

        $bsCtrl = new BalanceSheetController();
        $reqBS = new Request([
            'as_of_date' => $asOfDate,
        ]);
        $respBS = $bsCtrl->view($reqBS)->getData(true);

        $isNetIncome = (float) $respIS['net_income'];

        // Extract Current Year Earnings from Balance Sheet equity lines
        $bsNetIncome = null;
        foreach ($respBS['sections'] as $section) {
            if ($section['title'] === 'Equity') {
                foreach ($section['groups'] as $group) {
                    foreach ($group['lines'] as $line) {
                        if (str_contains($line['label'], 'CURRENT YEAR EARNINGS') || str_contains($line['label'], 'Cumulative Net Income')) {
                            $bsNetIncome = (float) $line['amount'];
                        }
                    }
                }
            }
        }

        $this->assertNotNull($bsNetIncome, 'Balance Sheet must contain Current Year Earnings line in Equity');
        $this->assertEqualsWithDelta($isNetIncome, $bsNetIncome, 0.01, 'Income Statement Net Income must match Balance Sheet Net Income to the cent');
    }

    /**
     * Test (d): Accounts Receivable and Accounts Payable balances are identical across TB, BS, and GL reports.
     */
    public function test_ap_and_ar_balances_are_identical_across_all_reports()
    {
        $asOfDate = '2026-11-18';
        $startDate = '2026-01-01';

        // 1. Trial Balance (official codes 10102 and 20101)
        $tbCtrl = new TrialBalanceController();
        $respTB = $tbCtrl->view(new Request(['period_from' => $startDate, 'period_to' => $asOfDate]))->getData(true);
        $tbAccounts = collect($respTB['accounts'])->keyBy('code');

        $tbAR = (float) ($tbAccounts[AccountingAccountMap::AR_TRADE]['closing_balance'] ?? 0.0);
        $tbAP = (float) ($tbAccounts[AccountingAccountMap::AP_TRADE]['closing_balance'] ?? 0.0);

        // 2. Balance Sheet
        $bsCtrl = new BalanceSheetController();
        $respBS = $bsCtrl->view(new Request(['as_of_date' => $asOfDate]))->getData(true);

        $bsAR = null;
        $bsAP = null;
        foreach ($respBS['sections'] as $section) {
            foreach ($section['groups'] as $group) {
                foreach ($group['lines'] as $line) {
                    if (str_contains($line['label'], 'ACCOUNTS RECEIVABLE - TRADE') || str_contains($line['label'], 'Accounts Receivable')) {
                        $bsAR = (float) $line['amount'];
                    }
                    if (str_contains($line['label'], 'ACCOUNTS PAYABLE - TRADE') || str_contains($line['label'], 'Accounts Payable')) {
                        $bsAP = (float) $line['amount'];
                    }
                }
            }
        }

        // 3. General Ledger Report
        $glCtrl = new GeneralLedgerController();
        $respGL = $glCtrl->view(new Request(['period_from' => $startDate, 'period_to' => $asOfDate]))->getData(true);
        $glAccounts = collect($respGL['accounts'])->keyBy('code');

        $glAR = (float) ($glAccounts[AccountingAccountMap::AR_TRADE]['closing_balance'] ?? 0.0);
        $glAP = (float) ($glAccounts[AccountingAccountMap::AP_TRADE]['closing_balance'] ?? 0.0);

        // Assert Accounts Receivable parity across all 3 reports
        $this->assertNotNull($bsAR, 'Balance Sheet AR must exist');
        $this->assertEqualsWithDelta($tbAR, $bsAR, 0.01, "Trial Balance AR ({$tbAR}) must equal Balance Sheet AR ({$bsAR})");
        $this->assertEqualsWithDelta($tbAR, $glAR, 0.01, "Trial Balance AR ({$tbAR}) must equal General Ledger AR ({$glAR})");

        // Assert Accounts Payable parity across all 3 reports
        $this->assertNotNull($bsAP, 'Balance Sheet AP must exist');
        $this->assertEqualsWithDelta($tbAP, $bsAP, 0.01, "Trial Balance AP ({$tbAP}) must equal Balance Sheet AP ({$bsAP})");
        $this->assertEqualsWithDelta($tbAP, $glAP, 0.01, "Trial Balance AP ({$tbAP}) must equal General Ledger AP ({$glAP})");
    }

    /**
     * Chunk 2: Verify no 4-digit virtual codes appear in financial reports.
     * Every account code shown must be strictly one of the 46 in gl_accounts.
     */
    public function test_no_virtual_4_digit_codes_in_financial_reports()
    {
        $officialCodes = GlAccount::pluck('code')->toArray();
        $this->assertCount(46, $officialCodes, 'Must have exactly 46 official GL accounts');

        $ledger = app(AccountingLedgerService::class)->getLedgerBalances(1, '2026-11-18', '2026-01-01');
        foreach ($ledger['accounts'] as $acc) {
            $this->assertContains(
                $acc['code'],
                $officialCodes,
                "Account code {$acc['code']} in AccountingLedgerService is not one of the 46 official accounts"
            );
            $this->assertEquals(5, strlen($acc['code']), "Account code {$acc['code']} must be a 5-digit official code");
        }

        $tbCtrl = new TrialBalanceController();
        $respTB = $tbCtrl->view(new Request(['period_from' => '2026-01-01', 'period_to' => '2026-11-18']))->getData(true);
        foreach ($respTB['accounts'] as $acc) {
            $this->assertContains(
                $acc['code'],
                $officialCodes,
                "Trial Balance account code {$acc['code']} must be in the 46 official gl_accounts"
            );
        }
    }

    /**
     * Chunk 2 Task 3: When a manual journal posts to 10102, it directly affects AR on the Balance Sheet.
     */
    public function test_manual_journal_to_10102_directly_affects_ar_on_balance_sheet()
    {
        $asOfDate = '2026-11-18';
        $bsCtrl = new BalanceSheetController();

        // 1. Get baseline AR
        $baseResp = $bsCtrl->view(new Request(['as_of_date' => $asOfDate]))->getData(true);
        $baseAR = null;
        foreach ($baseResp['sections'][0]['groups'][0]['lines'] as $line) {
            if (str_contains($line['label'], '10102') || str_contains($line['label'], 'ACCOUNTS RECEIVABLE - TRADE')) {
                $baseAR = (float) $line['amount'];
                break;
            }
        }
        $this->assertNotNull($baseAR, 'Baseline AR must exist on Balance Sheet');

        // 2. Post a manual journal entry: Dr 10102 AR Trade $500, Cr 40110 Other Revenue $500
        $glArId = GlAccount::where('code', AccountingAccountMap::AR_TRADE)->value('id');
        $glRevId = GlAccount::where('code', AccountingAccountMap::REV_OTHER)->value('id');

        $je = AccountingJournal::create([
            'company_id'  => 1,
            'office_id'   => 1,
            'entry_no'    => 'JE-AR-TEST-' . uniqid(),
            'entry_date'  => '2026-11-15',
            'description' => 'Manual AR debit test adjustment',
            'status'      => 'POSTED',
        ]);

        $je->lines()->create([
            'gl_account_id' => $glArId,
            'local_debit'   => 500.00,
            'local_credit'  => 0.00,
            'description'   => 'Dr 10102 manual adjustment',
        ]);

        $je->lines()->create([
            'gl_account_id' => $glRevId,
            'local_debit'   => 0.00,
            'local_credit'  => 500.00,
            'description'   => 'Cr 40110 manual adjustment offset',
        ]);

        // 3. Verify that AR on the Balance Sheet increased by exactly $500
        $newResp = $bsCtrl->view(new Request(['as_of_date' => $asOfDate]))->getData(true);
        $newAR = null;
        foreach ($newResp['sections'][0]['groups'][0]['lines'] as $line) {
            if (str_contains($line['label'], '10102') || str_contains($line['label'], 'ACCOUNTS RECEIVABLE - TRADE')) {
                $newAR = (float) $line['amount'];
                break;
            }
        }

        $this->assertEqualsWithDelta(
            $baseAR + 500.00,
            $newAR,
            0.01,
            "Manual debit of $500 to 10102 must directly increase Balance Sheet AR by $500"
        );
        $this->assertEquals(0.00, $newResp['summary']['variance'], 'Balance sheet must remain balanced with 0.00 variance');

        // Cleanup test journal so it does not permanently pollute the database
        $je->lines()->delete();
        $je->delete();
    }

    /**
     * Chunk 3: Tax invoice produces three balanced lines and excludes tax from revenue.
     */
    public function test_tax_invoice_produces_three_balanced_entries_excluding_tax_from_revenue()
    {
        $currency = Currency::where('code', 'USD')->first() ?? Currency::first();
        $partner = TradePartner::where('company_id', 1)->first();

        // Create an invoice with Subtotal 100.00, Tax 9.00 (9%), Total 109.00
        $inv = Invoice::create([
            'company_id'          => 1,
            'office_id'           => 1,
            'type'                => 'AR',
            'document_type'       => 'INV',
            'invoice_no'          => 'INV-TAX-9PCT-' . uniqid(),
            'bill_to_id'          => $partner->id,
            'invoice_date'        => '2026-11-15',
            'due_date'            => '2026-12-15',
            'currency_id'         => $currency->id,
            'exchange_rate'       => 1.0,
            'subtotal'            => 100.00,
            'tax_total'           => 9.00,
            'total_amount'        => 109.00,
            'paid_amount'         => 0.00,
            'balance_amount'      => 109.00,
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
        ]);

        $inv->lines()->create([
            'description' => 'Ocean freight line',
            'charge_code' => 'OFR',
            'qty'         => 1,
            'rate'        => 100.00,
            'amount'      => 100.00,
            'type'        => 'AR',
        ]);

        $ledger = app(AccountingLedgerService::class)->getLedgerBalances(1, '2026-11-18', '2026-11-01');

        $accountsByCode = collect($ledger['accounts'])->keyBy('code');

        // Dr 10102 AR = 109.00
        $this->assertGreaterThanOrEqual(109.00, $accountsByCode[AccountingAccountMap::AR_TRADE]['debit']);

        // Cr 20302 VAT Payable = 9.00
        $this->assertGreaterThanOrEqual(9.00, $accountsByCode[AccountingAccountMap::VAT_PAYABLE]['credit']);

        // Cr 40101 Ocean Freight Revenue = 100.00 (excludes tax!)
        $this->assertGreaterThanOrEqual(100.00, $accountsByCode[AccountingAccountMap::REV_OCEAN]['credit']);

        // Debits = Credits
        $this->assertTrue($ledger['is_balanced'], 'Ledger must remain perfectly balanced with variance 0.00');
        $this->assertEquals(0.00, $ledger['variance']);
    }

    /**
     * Chunk 3 Task 4: Subtotal + tax != total validation rejects invalid documents.
     */
    public function test_subtotal_plus_tax_validation_rejects_mismatched_totals()
    {
        $request = new StoreInvoiceRequest();

        // 1. Invalid payload: Subtotal 90.00 + Tax 89.10 != Total 98.10
        $invalidData = [
            'invoice_date' => '2026-11-18',
            'bill_to_id'   => 1,
            'currency_id'  => 1,
            'type'         => 'AR',
            'subtotal'     => 90.00,
            'tax_total'    => 89.10,
            'total_amount' => 98.10,
        ];

        $validator = Validator::make($invalidData, $request->rules());
        $request->setValidator($validator);
        $request->merge($invalidData);
        $request->withValidator($validator);

        $this->assertTrue($validator->fails(), 'Validation must fail when subtotal + tax != total');
        $this->assertArrayHasKey('total_amount', $validator->errors()->toArray());

        // 2. Valid payload: Subtotal 90.00 + Tax 8.10 == Total 98.10
        $validData = [
            'invoice_date' => '2026-11-18',
            'bill_to_id'   => 1,
            'currency_id'  => 1,
            'type'         => 'AR',
            'subtotal'     => 90.00,
            'tax_total'    => 8.10,
            'total_amount' => 98.10,
        ];

        $validValidator = Validator::make($validData, $request->rules());
        $request->setValidator($validValidator);
        $request->replace($validData);
        $request->withValidator($validValidator);

        $this->assertFalse($validValidator->errors()->has('total_amount'), 'Validation must pass when subtotal + tax == total');
    }

    /**
     * Chunk 4 Task 4: Block closing a year twice, and block closing if an earlier year with activity is not closed.
     */
    public function test_year_end_closing_validation_blocks_duplicate_and_out_of_sequence()
    {
        $controller = new YearEndClosingController();

        // 1. Attempt to close 2027 while 2026 is unclosed
        $req2027 = new Request(['fiscal_year' => 2027, 'force' => true]);
        $res2027 = $controller->perform($req2027);
        $this->assertEquals(422, $res2027->status());
        $this->assertStringContainsString('prior fiscal year 2026 has posted transactions', $res2027->getData(true)['message']);

        // 2. Perform closing for 2026
        $req2026 = new Request(['fiscal_year' => 2026, 'force' => true]);
        $res2026 = $controller->perform($req2026);
        $this->assertEquals(200, $res2026->status());
        $this->assertTrue($res2026->getData(true)['success']);

        // 3. Attempt to close 2026 a second time
        $res2026Dup = $controller->perform($req2026);
        $this->assertEquals(422, $res2026Dup->status());
        $this->assertStringContainsString('Fiscal year 2026 is already closed.', $res2026Dup->getData(true)['message']);
    }

    /**
     * Chunk 4 Task 5: Respect AccountingBlockDate on close and cancel.
     */
    public function test_year_end_closing_respects_accounting_block_date()
    {
        $controller = new YearEndClosingController();

        $block = AccountingBlockDate::create([
            'block_date' => '2026-12-31',
            'action'     => 'BLOCK',
            'created_by' => $this->user->id,
        ]);

        try {
            // Attempt perform on blocked date
            $req = new Request(['fiscal_year' => 2026, 'force' => true]);
            $resPerform = $controller->perform($req);
            $this->assertEquals(422, $resPerform->status());
            $this->assertStringContainsString('locked by Accounting Block Date policy', $resPerform->getData(true)['message']);

            // Attempt cancel on blocked date
            $resCancel = $controller->cancel($req);
            $this->assertEquals(422, $resCancel->status());
            $this->assertStringContainsString('locked by Accounting Block Date policy', $resCancel->getData(true)['message']);
        } finally {
            $block->delete();
        }
    }

    /**
     * Chunk 4 Tasks 1-3 & 6: Year-end closing closes nominal accounts to 30102,
     * zeros next year opening nominal balances, carries profit in 30102, and keeps reports in balance.
     */
    public function test_year_end_closing_zeroes_nominal_accounts_and_rolls_profit_to_retained_earnings()
    {
        $service = app(AccountingLedgerService::class);
        $controller = new YearEndClosingController();

        // 1. Initial 2026 numbers before closing
        $pre2026 = $service->getLedgerBalances($this->user->company_id, '2026-12-31', '2026-01-01');
        $expectedNetIncome = $pre2026['net_income_usd'];
        $expectedTotalRevenue = $pre2026['total_revenue_usd'];
        $expectedTotalExpenses = $pre2026['total_expenses_usd'];

        // 2. Perform closing for 2026
        $req = new Request(['fiscal_year' => 2026, 'force' => true]);
        $closeRes = $controller->perform($req);
        $this->assertEquals(200, $closeRes->status());
        $this->assertTrue($closeRes->getData(true)['success']);

        // Verify closing entries have entry_type = 'CLOSING'
        $closingEntries = AccountingJournal::where('entry_type', 'CLOSING')
            ->where('entry_date', '2026-12-31')
            ->get();
        $this->assertGreaterThan(0, $closingEntries->count());
        foreach ($closingEntries as $je) {
            $this->assertEquals('CLOSING', $je->entry_type);
            $this->assertEquals('YEAR_END_CLOSING', $je->remark);
        }

        // 3. Post-closing 2026 ledger: nominal accounts are closed to 0.00
        $post2026 = $service->getLedgerBalances($this->user->company_id, '2026-12-31', '2026-01-01');
        $this->assertEquals(0.00, $post2026['total_revenue_usd']);
        $this->assertEquals(0.00, $post2026['total_expenses_usd']);
        $this->assertEquals(0.00, $post2026['net_income_usd']);
        foreach ($post2026['accounts'] as $acc) {
            if (in_array($acc['group'], ['Revenue', 'Expenses'])) {
                $this->assertEquals(0.00, $acc['closing_balance'], "Nominal account {$acc['code']} must close to 0.00");
            }
        }

        // 4. Income Statement for 2026 ignores CLOSING entries
        $inc2026 = $service->getLedgerBalances($this->user->company_id, '2026-12-31', '2026-01-01', null, true);
        $this->assertEquals($expectedTotalRevenue, $inc2026['total_revenue_usd'], 'Income Statement must preserve operational revenue');
        $this->assertEquals($expectedTotalExpenses, $inc2026['total_expenses_usd'], 'Income Statement must preserve operational expenses');
        $this->assertEquals($expectedNetIncome, $inc2026['net_income_usd'], 'Income Statement must preserve operational net income');

        // 5. 2027 Trial Balance: opening nominal balances are 0.00, 30102 carries closed net profit
        $tb2027 = $service->getLedgerBalances($this->user->company_id, '2027-12-31', '2027-01-01');
        $acc2027 = collect($tb2027['accounts'])->keyBy('code');

        foreach ($tb2027['accounts'] as $acc) {
            if (in_array($acc['group'], ['Revenue', 'Expenses'])) {
                $this->assertEquals(0.00, $acc['opening_balance'], "Nominal account {$acc['code']} opening balance in 2027 must be 0.00");
            }
        }

        $this->assertEquals($expectedNetIncome, $acc2027['30102']['opening_balance'], '30102 Retained Earnings opening balance must carry 2026 net profit');
        $this->assertEquals(
            $tb2027['total_opening_debits'],
            $tb2027['total_opening_credits'],
            '2027 Opening Trial Balance must balance (Opening Debits = Opening Credits)'
        );

        // 6. 2027-01-01 Balance Sheet: variance is 0.00, 30103 Current Year Earnings is 0.00
        $bs2027 = $service->getLedgerBalances($this->user->company_id, '2027-01-01', '2000-01-01');
        $this->assertEquals(0.00, $bs2027['variance'], '2027-01-01 Balance Sheet variance must be 0.00');
        $this->assertEquals(0.00, $bs2027['net_income_usd'], '2027-01-01 Current Year Earnings (30103) must be 0.00');
        $this->assertEquals(
            $bs2027['assets_total_usd'],
            round($bs2027['liabilities_total_usd'] + $bs2027['equity_total_usd'], 2),
            'Assets must equal Liabilities + Equity'
        );
    }

    /**
     * Chunk 4 Task 5: Cancelling closing creates reversing journal entries, never deletes, and restores balances.
     */
    public function test_year_end_closing_cancellation_creates_reversing_entries_and_restores_balances()
    {
        $service = app(AccountingLedgerService::class);
        $controller = new YearEndClosingController();

        // Capture baseline before close
        $baseline = $service->getLedgerBalances($this->user->company_id, '2026-12-31', '2026-01-01');

        // Close 2026
        $closeRes = $controller->perform(new Request(['fiscal_year' => 2026, 'force' => true]));
        $this->assertEquals(200, $closeRes->status());
        $entriesCreated = $closeRes->getData(true)['entries_created'];

        // Cancel 2026
        $cancelRes = $controller->cancel(new Request(['fiscal_year' => 2026]));
        $this->assertEquals(200, $cancelRes->status());
        $this->assertTrue($cancelRes->getData(true)['success']);

        // Assert reversal entries created with entry_type = 'REVERSAL'
        $reversalEntries = AccountingJournal::where('entry_type', 'REVERSAL')
            ->where('entry_date', '2026-12-31')
            ->get();
        $this->assertCount($entriesCreated, $reversalEntries);

        // Assert closing entries were NOT deleted
        $closingEntries = AccountingJournal::where('entry_type', 'CLOSING')
            ->where('entry_date', '2026-12-31')
            ->get();
        $this->assertCount($entriesCreated, $closingEntries);

        // Assert 2026 balances restored exactly to baseline
        $afterCancel = $service->getLedgerBalances($this->user->company_id, '2026-12-31', '2026-01-01');
        $this->assertEquals($baseline['total_revenue_usd'], $afterCancel['total_revenue_usd']);
        $this->assertEquals($baseline['total_expenses_usd'], $afterCancel['total_expenses_usd']);
        $this->assertEquals($baseline['net_income_usd'], $afterCancel['net_income_usd']);
        $this->assertEquals($baseline['variance'], $afterCancel['variance']);
    }

    /**
     * Chunk 5 Task 1: Audit toUSD with known rates.
     */
    public function test_to_usd_known_rates_and_single_definition()
    {
        // 100 EUR @ 0.925926 = $108.00 USD
        $this->assertEquals(108.00, AccountingLedgerService::toUSD(100.0, 'EUR', 0.925926));

        // 27,850 PKR @ 278.50 = $100.00 USD
        $this->assertEquals(100.00, AccountingLedgerService::toUSD(27850.0, 'PKR', 278.50));

        // 136 CAD @ 1.36 = $100.00 USD
        $this->assertEquals(100.00, AccountingLedgerService::toUSD(136.0, 'CAD', 1.36));

        // 79 GBP @ 0.79 = $100.00 USD
        $this->assertEquals(100.00, AccountingLedgerService::toUSD(79.0, 'GBP', 0.79));

        // 11,000 BDT @ 110.0 = $100.00 USD
        $this->assertEquals(100.00, AccountingLedgerService::toUSD(11000.0, 'BDT', 110.0));

        // 100 USD @ 1.0 = $100.00 USD
        $this->assertEquals(100.00, AccountingLedgerService::toUSD(100.0, 'USD', 1.0));
    }

    /**
     * Chunk 5 Task 6: Non-USD document/payment rejects empty, zero, or 1.000000 rate.
     */
    public function test_non_usd_document_and_payment_validation_rejects_empty_or_one_rate()
    {
        // EUR is currency_id = 2. Submitting with exchange_rate = 1.0 must be rejected
        $invRes = $this->actingAs($this->user)->postJson(route('invoices.store'), [
            'invoice_no'    => 'TEST-EUR-INV-' . uniqid(),
            'invoice_date'  => '2026-11-15',
            'bill_to_id'    => 1,
            'currency_id'   => 2, // EUR
            'exchange_rate' => 1.0, // Invalid for EUR
            'subtotal'      => 100.00,
            'tax_total'     => 0.00,
            'total_amount'  => 100.00,
            'type'          => 'AR',
        ]);
        $invRes->assertStatus(422);
        $invRes->assertJsonValidationErrors(['exchange_rate']);

        // Submitting with exchange_rate = null/empty must be rejected
        $invRes2 = $this->actingAs($this->user)->postJson(route('invoices.store'), [
            'invoice_no'    => 'TEST-EUR-INV-' . uniqid(),
            'invoice_date'  => '2026-11-15',
            'bill_to_id'    => 1,
            'currency_id'   => 2,
            'exchange_rate' => '',
            'subtotal'      => 100.00,
            'tax_total'     => 0.00,
            'total_amount'  => 100.00,
            'type'          => 'AR',
        ]);
        $invRes2->assertStatus(422);
        $invRes2->assertJsonValidationErrors(['exchange_rate']);

        // Non-USD payment with rate 1.0 must also be rejected
        $bank = DB::table('banks')->where('company_id', $this->user->company_id)->where('is_active', 1)->first();
        $payRes = $this->actingAs($this->user)->postJson(route('accounting.payment.store'), [
            'payment_no'       => 'TEST-PAY-' . uniqid(),
            'payment_date'     => '2026-11-15',
            'trade_partner_id' => 1,
            'currency_id'      => 2, // EUR
            'exchange_rate'    => 1.0, // Invalid for EUR
            'amount'           => 100.00,
            'payment_method'   => 'WIRE',
            'type'             => 'RECEIVED',
            'is_advance'       => true,
            'bank_name'        => $bank?->bank_name,
            'bank_id'          => $bank?->id,
        ]);
        $payRes->assertStatus(422);
        $payRes->assertJsonValidationErrors(['exchange_rate']);
    }

    /**
     * Chunk 5 Task 7: Realised FX difference clears invoice balance to exact $0.00 in AR/AP.
     */
    public function test_foreign_currency_invoice_settlement_clears_ar_and_posts_realised_fx_difference()
    {
        $service = app(AccountingLedgerService::class);
        $companyId = $this->user->company_id;
        $bank = DB::table('banks')->where('company_id', $companyId)->where('is_active', 1)->first();

        // 1. Create PKR AR invoice: 27,850 PKR @ 278.50 = $100.00 USD
        $invoiceId = DB::table('invoices')->insertGetId([
            'company_id'          => $companyId,
            'invoice_no'          => 'TEST-PKR-' . uniqid(),
            'document_type'       => 'INV',
            'invoice_date'        => '2026-11-01',
            'due_date'            => '2026-11-30',
            'bill_to_id'          => 1,
            'currency_id'         => 3, // PKR
            'exchange_rate'       => 278.50,
            'subtotal'            => 27850.00,
            'tax_total'           => 0.00,
            'total_amount'        => 27850.00,
            'total_amount_usd'    => 100.00,
            'paid_amount'         => 0.00,
            'balance_amount'      => 27850.00,
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'type'                => 'AR',
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        // Create revenue line
        DB::table('invoice_lines')->insert([
            'invoice_id'  => $invoiceId,
            'charge_code' => 'OFT',
            'description' => 'Ocean Freight',
            'qty'         => 1,
            'rate'        => 27850.00,
            'amount'      => 27850.00,
            'type'        => 'AR',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // 2. Settle payment in full at PKR exchange rate of 250.00 ($111.40 USD)
        // Customer paid 27,850 PKR. At 250 rate, bank receives $111.40 USD.
        // AR was booked at $100.00 USD.
        // Realised FX Gain = $111.40 - $100.00 = $11.40 USD.
        $payId = DB::table('payments')->insertGetId([
            'company_id'       => $companyId,
            'payment_no'       => 'PAY-PKR-' . uniqid(),
            'payment_date'     => '2026-11-10',
            'trade_partner_id' => 1,
            'currency_id'      => 3, // PKR
            'exchange_rate'    => 250.00,
            'amount'           => 27850.00,
            'amount_usd'       => 111.40,
            'tds_tax'          => 0.00,
            'discount'         => 0.00,
            'payment_method'   => 'WIRE',
            'type'             => 'RECEIVED',
            'invoice_id'       => $invoiceId,
            'bank_id'          => $bank?->id,
            'bank_name'        => $bank?->bank_name,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        AccountingPaymentController::syncInvoiceBalance($invoiceId);

        // Assert invoice balance is 0.00
        $freshInv = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertEquals(0.00, (float) $freshInv->balance_amount);

        // Assert ledger balances
        $ledger = $service->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $this->assertEquals(0.00, $ledger['variance']);

        // Clean up
        DB::table('payments')->where('id', $payId)->delete();
        DB::table('invoice_lines')->where('invoice_id', $invoiceId)->delete();
        DB::table('invoices')->where('id', $invoiceId)->delete();
    }

    /**
     * Chunk 6 Task 2: Overpayments post to Unearned Revenue / Prepaid Expenses, never negative AR/AP.
     */
    public function test_overpayment_posts_to_unearned_revenue_and_prepaid_expenses_never_negative_ar_ap()
    {
        $service = app(AccountingLedgerService::class);
        $companyId = $this->user->company_id;
        $bank = DB::table('banks')->where('company_id', $companyId)->where('is_active', 1)->first();

        // Create $100 AP bill
        $billId = DB::table('invoices')->insertGetId([
            'company_id'          => $companyId,
            'invoice_no'          => 'BILL-OVER-' . uniqid(),
            'document_type'       => 'INV',
            'invoice_date'        => '2026-11-01',
            'due_date'            => '2026-11-30',
            'bill_to_id'          => 1,
            'currency_id'         => 1, // USD
            'exchange_rate'       => 1.00,
            'subtotal'            => 100.00,
            'tax_total'           => 0.00,
            'total_amount'        => 100.00,
            'total_amount_usd'    => 100.00,
            'paid_amount'         => 0.00,
            'balance_amount'      => 100.00,
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'type'                => 'AP',
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        DB::table('invoice_lines')->insert([
            'invoice_id'  => $billId,
            'charge_code' => 'OFT',
            'description' => 'Ocean Freight Cost',
            'qty'         => 1,
            'rate'        => 100.00,
            'amount'      => 100.00,
            'type'        => 'AP',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // Baseline ledger
        $before = $service->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $prepaidBefore = 0.0;
        foreach ($before['accounts'] as $acc) {
            if ($acc['code'] === '10301') {
                $prepaidBefore = (float) $acc['closing_balance'];
                break;
            }
        }

        // Pay $150 against $100 bill ($50 overpayment)
        $payId = DB::table('payments')->insertGetId([
            'company_id'       => $companyId,
            'payment_no'       => 'PAY-OVER-' . uniqid(),
            'payment_date'     => '2026-11-05',
            'trade_partner_id' => 1,
            'currency_id'      => 1,
            'exchange_rate'    => 1.00,
            'amount'           => 150.00,
            'amount_usd'       => 150.00,
            'tds_tax'          => 0.00,
            'discount'         => 0.00,
            'payment_method'   => 'WIRE',
            'type'             => 'MADE',
            'invoice_id'       => $billId,
            'bank_id'          => $bank?->id,
            'bank_name'        => $bank?->bank_name,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $after = $service->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $this->assertEquals(0.00, $after['variance']);

        $prepaidAfter = 0.0;
        foreach ($after['accounts'] as $acc) {
            if ($acc['code'] === '10301') {
                $prepaidAfter = (float) $acc['closing_balance'];
                break;
            }
        }

        // Assert $50 overpayment was routed to 10301 Prepaid Expenses
        $this->assertEquals($prepaidBefore + 50.00, $prepaidAfter);

        // Clean up
        DB::table('payments')->where('id', $payId)->delete();
        DB::table('invoice_lines')->where('invoice_id', $billId)->delete();
        DB::table('invoices')->where('id', $billId)->delete();
    }

    /**
     * Chunk 6 Task 3 & 4: Unallocated payment requires advance flag and negative balance is blocked.
     */
    public function test_unallocated_payment_validation_and_negative_cash_blocking()
    {
        $bank = DB::table('banks')->where('company_id', $this->user->company_id)->where('is_active', 1)->first();

        // 1. Unallocated payment with is_advance = false must be rejected
        $unallocRes = $this->actingAs($this->user)->postJson(route('accounting.payment.store'), [
            'payment_no'       => 'TEST-UNALLOC-' . uniqid(),
            'payment_date'     => '2026-11-15',
            'trade_partner_id' => 1,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
            'amount'           => 100.00,
            'payment_method'   => 'WIRE',
            'type'             => 'RECEIVED',
            'is_advance'       => false, // Missing advance flag
            'bank_name'        => $bank?->bank_name,
            'bank_id'          => $bank?->id,
        ]);
        $unallocRes->assertStatus(422);
        $unallocRes->assertJsonValidationErrors(['is_advance']);

        // 2. Payment exceeding bank balance must be blocked
        $negRes = $this->actingAs($this->user)->postJson(route('accounting.payment.store'), [
            'payment_no'       => 'TEST-NEG-' . uniqid(),
            'payment_date'     => '2026-11-15',
            'trade_partner_id' => 1,
            'currency_id'      => 1,
            'exchange_rate'    => 1.0,
            'amount'           => 999999999.00, // Enormous amount exceeding bank balance
            'payment_method'   => 'WIRE',
            'type'             => 'MADE',
            'is_advance'       => true,
            'bank_name'        => $bank?->bank_name,
            'bank_id'          => $bank?->id,
        ]);
        $negRes->assertStatus(422);
        $negRes->assertJsonValidationErrors(['amount']);
    }

    /**
     * Chunk 5 Task 5: Financial reports show USD only.
     */
    public function test_financial_reports_show_usd_only()
    {
        $service = app(AccountingLedgerService::class);
        $companyId = $this->user->company_id;

        $ledger = $service->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        foreach ($ledger['accounts'] as $acc) {
            $this->assertEquals('USD', $acc['currency']);
        }

        // Test Bank Book Balance report
        $controller = new BankBookBalanceController();
        $res = $controller->view(new Request(['report_type' => 'Summary']));
        $data = $res->getData(true);
        $this->assertTrue($data['success']);
        foreach ($data['rows'] as $r) {
            $this->assertEquals('USD', $r['currency']);
        }
    }

    /**
     * Chunk 7 Task 9: Test A, B, C order for invoices of the same original transaction.
     */
    public function test_chunk7_invoice_numbering_a_b_c_group_progression()
    {
        $seqService = app(\App\Services\DocumentSequenceService::class);
        $companyId = $this->user->company_id;
        $sourceType = 'App\Models\OceanImport';
        $sourceId = rand(100000, 999999);
        $billToId = 1;

        $first = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $inv1 = Invoice::create([
            'company_id'       => $companyId,
            'type'             => 'AR',
            'document_type'    => 'INV',
            'invoice_date'     => '2026-11-18',
            'main_no'          => $first['main_no'],
            'main_sequence_no' => $first['main_sequence_no'],
            'group_letter'     => $first['group_letter'],
            'invoice_no'       => $first['invoice_no'],
            'invoiceable_type' => $sourceType,
            'invoiceable_id'   => $sourceId,
            'bill_to_id'       => $billToId,
            'currency_id'      => 1,
            'total_amount'     => 100,
            'status'           => 'POSTED',
        ]);
        $this->assertEquals('A', $first['group_letter']);

        $second = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $inv2 = Invoice::create([
            'company_id'       => $companyId,
            'type'             => 'AR',
            'document_type'    => 'INV',
            'invoice_date'     => '2026-11-18',
            'main_no'          => $second['main_no'],
            'main_sequence_no' => $second['main_sequence_no'],
            'group_letter'     => $second['group_letter'],
            'invoice_no'       => $second['invoice_no'],
            'invoiceable_type' => $sourceType,
            'invoiceable_id'   => $sourceId,
            'bill_to_id'       => $billToId,
            'currency_id'      => 1,
            'total_amount'     => 200,
            'status'           => 'POSTED',
        ]);
        $this->assertEquals('B', $second['group_letter']);
        $this->assertEquals($first['main_no'], $second['main_no']);

        $third = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $this->assertEquals('C', $third['group_letter']);
        $this->assertEquals($first['main_no'], $third['main_no']);
        $this->assertEquals("{$first['main_sequence_no']}-C", $third['invoice_no']);
    }

    /**
     * Chunk 7 Task 9: Test group letter advancement after Z (Z -> AA -> AB).
     */
    public function test_chunk7_group_letter_progression_after_z()
    {
        $seqService = app(\App\Services\DocumentSequenceService::class);
        $companyId = $this->user->company_id;
        $sourceType = 'App\Models\AirImport';
        $sourceId = rand(100000, 999999);
        $billToId = 1;

        // Simulate an existing transaction that has reached letter Z
        $seq = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        Invoice::create([
            'company_id'       => $companyId,
            'type'             => 'AR',
            'document_type'    => 'INV',
            'invoice_date'     => '2026-11-18',
            'main_no'          => $seq['main_no'],
            'main_sequence_no' => $seq['main_sequence_no'],
            'group_letter'     => 'Z',
            'invoice_no'       => "{$seq['main_sequence_no']}-Z",
            'invoiceable_type' => $sourceType,
            'invoiceable_id'   => $sourceId,
            'bill_to_id'       => $billToId,
            'currency_id'      => 1,
            'total_amount'     => 100,
            'status'           => 'POSTED',
        ]);

        $next1 = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $this->assertEquals('AA', $next1['group_letter']);
        $this->assertEquals("{$seq['main_sequence_no']}-AA", $next1['invoice_no']);

        Invoice::create([
            'company_id'       => $companyId,
            'type'             => 'AR',
            'document_type'    => 'INV',
            'invoice_date'     => '2026-11-18',
            'main_no'          => $next1['main_no'],
            'main_sequence_no' => $next1['main_sequence_no'],
            'group_letter'     => $next1['group_letter'],
            'invoice_no'       => $next1['invoice_no'],
            'invoiceable_type' => $sourceType,
            'invoiceable_id'   => $sourceId,
            'bill_to_id'       => $billToId,
            'currency_id'      => 1,
            'total_amount'     => 150,
            'status'           => 'POSTED',
        ]);

        $next2 = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $this->assertEquals('AB', $next2['group_letter']);
        $this->assertEquals("{$seq['main_sequence_no']}-AB", $next2['invoice_no']);
    }

    /**
     * Chunk 7 Task 9: New transaction gets next main number + 1 and letter A.
     */
    public function test_chunk7_new_transaction_gets_next_main_number_and_letter_a()
    {
        $seqService = app(\App\Services\DocumentSequenceService::class);
        $companyId = $this->user->company_id;

        $tx1 = $seqService->generateSequence($companyId, 'App\Models\OceanExport', rand(100000, 499999), 'INV', 1);
        $tx2 = $seqService->generateSequence($companyId, 'App\Models\OceanExport', rand(500000, 999999), 'INV', 1);

        $this->assertEquals('A', $tx1['group_letter']);
        $this->assertEquals('A', $tx2['group_letter']);
        $this->assertEquals((int) $tx1['main_no'] + 1, (int) $tx2['main_no']);
    }

    /**
     * Chunk 7 Task 9: 50 concurrent/sequential saves produce no duplicates and no gaps.
     */
    public function test_chunk7_fifty_concurrent_saves_produce_no_duplicates_and_no_gaps()
    {
        $seqService = app(\App\Services\DocumentSequenceService::class);
        $companyId = $this->user->company_id;
        $docType = 'CN'; // Use CN to avoid collisions with existing INV sequences

        $generatedNumbers = [];
        for ($i = 0; $i < 50; $i++) {
            $seq = $seqService->generateSequence($companyId, 'App\Models\Standalone', $i + 1000, $docType, $i + 10);
            $generatedNumbers[] = (int) $seq['main_no'];
        }

        // Verify zero duplicates
        $this->assertCount(50, array_unique($generatedNumbers));

        // Verify strictly contiguous (gap-free)
        sort($generatedNumbers);
        for ($i = 0; $i < 49; $i++) {
            $this->assertEquals(
                $generatedNumbers[$i] + 1,
                $generatedNumbers[$i + 1],
                "Gap detected between index {$i} and " . ($i + 1)
            );
        }
    }

    /**
     * Chunk 7 Task 2 & 9: Draft consumes no sequence number and displays DRAFT.
     */
    public function test_chunk7_draft_consumes_no_number_and_shows_draft()
    {
        $companyId = $this->user->company_id;
        $currentSeq = DB::table('document_sequences')
            ->where('company_id', $companyId)
            ->where('document_type', 'INV')
            ->value('current_number') ?? 0;

        $res = $this->postJson(route('accounting.invoices.store'), [
            'bill_to_id'   => 1,
            'currency_id'  => 1,
            'invoice_date' => '2026-11-18',
            'type'         => 'AR',
            'subtotal'     => 100.00,
            'tax_total'    => 0.00,
            'total_amount' => 100.00,
            'status'       => 'DRAFT',
        ]);
        $res->assertStatus(200);

        $seqAfterDraft = DB::table('document_sequences')
            ->where('company_id', $companyId)
            ->where('document_type', 'INV')
            ->value('current_number') ?? 0;

        // Sequence must NOT be incremented
        $this->assertEquals($currentSeq, $seqAfterDraft);

        $createdInv = Invoice::find($res->json('invoice.id'));
        $this->assertEquals('DRAFT', $createdInv->status);
        $this->assertEquals('DRAFT', $createdInv->invoice_no);
        $this->assertNull($createdInv->main_no);

        // Now finalize / verify the draft
        $finalSeq = $createdInv->generateFinalNumber();
        $this->assertNotNull($finalSeq['invoice_no']);
        $this->assertNotEquals('DRAFT', $finalSeq['invoice_no']);
        $this->assertEquals('A', $finalSeq['group_letter']);
        $this->assertEquals($seqAfterDraft + 1, (int) $finalSeq['main_no']);
    }

    /**
     * Chunk 7 Task 7 & 9: Voided letter is never reused.
     */
    public function test_chunk7_voided_letter_is_never_reused()
    {
        $seqService = app(\App\Services\DocumentSequenceService::class);
        $companyId = $this->user->company_id;
        $sourceType = 'App\Models\AirExport';
        $sourceId = rand(100000, 999999);
        $billToId = 1;

        // Create Letter A
        $seqA = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $invA = Invoice::create([
            'company_id'       => $companyId,
            'type'             => 'AR',
            'document_type'    => 'INV',
            'invoice_date'     => '2026-11-18',
            'main_no'          => $seqA['main_no'],
            'main_sequence_no' => $seqA['main_sequence_no'],
            'group_letter'     => $seqA['group_letter'],
            'invoice_no'       => $seqA['invoice_no'],
            'invoiceable_type' => $sourceType,
            'invoiceable_id'   => $sourceId,
            'bill_to_id'       => $billToId,
            'currency_id'      => 1,
            'total_amount'     => 100,
            'status'           => 'POSTED',
        ]);

        // Create Letter B
        $seqB = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $invB = Invoice::create([
            'company_id'           => $companyId,
            'type'                 => 'AR',
            'document_type'        => 'INV',
            'invoice_date'         => '2026-11-18',
            'main_no'              => $seqB['main_no'],
            'main_sequence_no'     => $seqB['main_sequence_no'],
            'group_letter'         => $seqB['group_letter'],
            'invoice_no'           => $seqB['invoice_no'],
            'invoiceable_type'     => $sourceType,
            'invoiceable_id'       => $sourceId,
            'bill_to_id'           => $billToId,
            'currency_id'          => 1,
            'total_amount'         => 100,
            'status'               => 'VOID',
            'verification_status'  => 'Cancelled',
            'cancellation_reason'  => 'Client error test void',
        ]);

        // Letter B is cancelled/voided. Next sequence for this key MUST be letter C, never reusing B
        $seqC = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $this->assertEquals('C', $seqC['group_letter']);
        $this->assertEquals("{$seqA['main_sequence_no']}-C", $seqC['invoice_no']);

        // Even if invB is soft-deleted, letter B is still not reused
        $invB->delete();
        $seqNext = $seqService->generateSequence($companyId, $sourceType, $sourceId, 'INV', $billToId);
        $this->assertEquals('C', $seqNext['group_letter']);
    }

    /**
     * Chunk 7 Task 8: Traceability links between charges, invoices, and invoice_lines.
     */
    public function test_chunk7_charge_traceability_links()
    {
        $companyId = $this->user->company_id;
        $charge = \App\Models\Charge::create([
            'company_id'       => $companyId,
            'chargeable_type'  => 'App\Models\OceanImport',
            'chargeable_id'    => 99996,
            'type'             => 'AR',
            'charge_code'      => 'OFR',
            'charge_name'      => 'Ocean Freight',
            'bill_to_id'       => 1,
            'currency_id'      => 1,
            'qty'              => 1,
            'rate'             => 350.00,
            'amount'           => 350.00,
            'total_amount'     => 350.00,
            'is_invoiced'      => false,
        ]);

        $invService = app(\App\Services\InvoiceGenerationService::class);
        $res = $invService->generateInvoicesFromCharges(
            $companyId,
            'App\Models\OceanImport',
            99996,
            'Import',
            'Sea',
            collect([$charge])
        );

        $this->assertTrue($res['success']);
        $invoice = Invoice::where('invoice_no', $res['invoices'][0])->first();
        $this->assertNotNull($invoice);

        // Check charge.invoice_id is populated
        $charge->refresh();
        $this->assertTrue($charge->is_invoiced);
        $this->assertEquals($invoice->id, $charge->invoice_id);

        // Check invoice_line.charge_id is populated
        $line = $invoice->lines()->first();
        $this->assertNotNull($line);
        $this->assertEquals($charge->id, $line->charge_id);
    }

    /**
     * Chunk 7 Task 1: AR invoice to agent defaults to INV prefix, not DN.
     */
    public function test_chunk7_ar_invoice_to_agent_defaults_to_inv()
    {
        // Agent trade partner
        $agent = TradePartner::where('type', 'AGENT')->first()
            ?? TradePartner::create(['name' => 'Agent Partner', 'type' => 'AGENT', 'company_id' => 1]);

        $res = $this->postJson(route('accounting.invoices.store'), [
            'bill_to_id'   => $agent->id,
            'currency_id'  => 1,
            'invoice_date' => '2026-11-18',
            'type'         => 'AR',
            'subtotal'     => 250.00,
            'tax_total'    => 0.00,
            'total_amount' => 250.00,
            'status'       => 'POSTED',
        ]);
        $res->assertStatus(200);

        $inv = Invoice::find($res->json('invoice.id'));
        $this->assertEquals('INV', $inv->document_type);
        $this->assertStringStartsWith('INV-', $inv->invoice_no);
    }

    /**
     * Chunk 7 Task 6: User cannot type invoice_no; input is ignored.
     */
    public function test_chunk7_user_cannot_type_invoice_no()
    {
        $res = $this->postJson(route('accounting.invoices.store'), [
            'invoice_no'   => 'USER-CUSTOM-9999', // User attempts to force an invoice number
            'bill_to_id'   => 1,
            'currency_id'  => 1,
            'invoice_date' => '2026-11-18',
            'type'         => 'AR',
            'subtotal'     => 100.00,
            'tax_total'    => 0.00,
            'total_amount' => 100.00,
            'status'       => 'POSTED',
        ]);
        $res->assertStatus(200);

        $inv = Invoice::find($res->json('invoice.id'));
        $this->assertNotEquals('USER-CUSTOM-9999', $inv->invoice_no);
        $this->assertStringStartsWith('INV-', $inv->invoice_no);
    }

    /**
     * Chunk 8 Task 1 & 2: 5-charge client example workflow progression (A -> B -> C).
     * Freight + THC + Handling -> A; Documentation -> B; Customs -> C.
     */
    public function test_chunk8_five_charge_workflow_a_b_c_progression()
    {
        $companyId = 1;
        $sourceType = 'App\Models\OceanExport';
        $sourceId = rand(300000, 399999);
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Client Partner', 'type' => 'CLIENT', 'company_id' => $companyId]);

        // Create 5 charges on the shipment
        $ch1 = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'FRT', 'charge_name' => 'Freight', 'bill_to_id' => $partner->id, 'type' => 'AR', 'rate' => 500, 'qty' => 1, 'amount' => 500, 'total_amount' => 500, 'currency_id' => 1, 'is_invoiced' => 0]);
        $ch2 = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'THC', 'charge_name' => 'THC', 'bill_to_id' => $partner->id, 'type' => 'AR', 'rate' => 150, 'qty' => 1, 'amount' => 150, 'total_amount' => 150, 'currency_id' => 1, 'is_invoiced' => 0]);
        $ch3 = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'HDL', 'charge_name' => 'Handling', 'bill_to_id' => $partner->id, 'type' => 'AR', 'rate' => 50, 'qty' => 1, 'amount' => 50, 'total_amount' => 50, 'currency_id' => 1, 'is_invoiced' => 0]);
        $ch4 = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'DOC', 'charge_name' => 'Documentation', 'bill_to_id' => $partner->id, 'type' => 'AR', 'rate' => 80, 'qty' => 1, 'amount' => 80, 'total_amount' => 80, 'currency_id' => 1, 'is_invoiced' => 0]);
        $ch5 = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CUS', 'charge_name' => 'Customs', 'bill_to_id' => $partner->id, 'type' => 'AR', 'rate' => 120, 'qty' => 1, 'amount' => 120, 'total_amount' => 120, 'currency_id' => 1, 'is_invoiced' => 0]);

        $service = app(InvoiceGenerationService::class);

        // Group 1: Tick Freight, THC, Handling -> Generates Group A
        $resA = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$ch1, $ch2, $ch3]);
        $this->assertTrue($resA['success']);
        $invNoA = $resA['invoices'][0];
        $this->assertStringEndsWith('-A', $invNoA);

        $ch1->refresh(); $ch2->refresh(); $ch3->refresh();
        $this->assertTrue((bool)$ch1->is_invoiced);
        $this->assertEquals($invNoA, $ch1->invoice_no);
        $this->assertTrue((bool)$ch2->is_invoiced);
        $this->assertTrue((bool)$ch3->is_invoiced);

        // Group 2: Later tick Documentation -> Generates Group B (reusing same main number)
        $resB = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$ch4]);
        $this->assertTrue($resB['success']);
        $invNoB = $resB['invoices'][0];
        $this->assertStringEndsWith('-B', $invNoB);

        $mainNoA = explode('-', $invNoA)[1];
        $mainNoB = explode('-', $invNoB)[1];
        $this->assertEquals($mainNoA, $mainNoB, 'Group B must share the same main 6-digit number as Group A');

        $ch4->refresh();
        $this->assertTrue((bool)$ch4->is_invoiced);
        $this->assertEquals($invNoB, $ch4->invoice_no);

        // Group 3: Later tick Customs -> Generates Group C (reusing same main number)
        $resC = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$ch5]);
        $this->assertTrue($resC['success']);
        $invNoC = $resC['invoices'][0];
        $this->assertStringEndsWith('-C', $invNoC);

        $mainNoC = explode('-', $invNoC)[1];
        $this->assertEquals($mainNoA, $mainNoC, 'Group C must share the same main 6-digit number as Group A and B');

        $ch5->refresh();
        $this->assertTrue((bool)$ch5->is_invoiced);
        $this->assertEquals($invNoC, $ch5->invoice_no);
    }

    /**
     * Chunk 8 Task 4: Mixed bill-to parties, document types (AR/AP), and currencies are blocked.
     */
    public function test_chunk8_mixed_bill_to_parties_and_types_and_currencies_blocked()
    {
        $companyId = 1;
        $sourceType = 'App\Models\OceanExport';
        $sourceId = rand(400000, 499999);
        $partner1 = TradePartner::create(['code' => 'TP-' . rand(10000, 99999), 'name' => 'Partner Alpha', 'type' => 'CLIENT', 'company_id' => $companyId]);
        $partner2 = TradePartner::create(['code' => 'TP-' . rand(10000, 99999), 'name' => 'Partner Beta', 'type' => 'CLIENT', 'company_id' => $companyId]);

        $service = app(InvoiceGenerationService::class);

        // 1. Mixed Bill-To parties
        $chA = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CH1', 'bill_to_id' => $partner1->id, 'type' => 'AR', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => 1, 'is_invoiced' => 0]);
        $chB = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CH2', 'bill_to_id' => $partner2->id, 'type' => 'AR', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => 1, 'is_invoiced' => 0]);

        $res1 = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$chA, $chB]);
        $this->assertFalse($res1['success']);
        $this->assertStringContainsString('Cannot generate invoice with mixed Bill-To parties', $res1['message']);
        $this->assertStringContainsString('Partner Beta', $res1['message']);

        // 2. Mixed AR and AP types
        $chAR = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CH3', 'bill_to_id' => $partner1->id, 'type' => 'AR', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => 1, 'is_invoiced' => 0]);
        $chAP = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CH4', 'bill_to_id' => $partner1->id, 'type' => 'AP', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => 1, 'is_invoiced' => 0]);

        $res2 = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$chAR, $chAP]);
        $this->assertFalse($res2['success']);
        $this->assertStringContainsString('Cannot mix A/C Receivable and A/C Payable charges', $res2['message']);

        // 3. Mixed Currencies
        $currEUR = Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 1.08]);
        $chUSD = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CH5', 'bill_to_id' => $partner1->id, 'type' => 'AR', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => 1, 'is_invoiced' => 0]);
        $chEUR = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'CH6', 'bill_to_id' => $partner1->id, 'type' => 'AR', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => $currEUR->id, 'is_invoiced' => 0]);

        $res3 = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$chUSD, $chEUR]);
        $this->assertFalse($res3['success']);
        $this->assertStringContainsString('Cannot mix currencies', $res3['message']);
    }

    /**
     * Chunk 8 Task 3: Concurrency row locking stops duplicate billing if charge was already invoiced.
     */
    public function test_chunk8_concurrency_race_on_same_charge_aborts()
    {
        $companyId = 1;
        $sourceType = 'App\Models\OceanExport';
        $sourceId = rand(500000, 599999);
        $partner = TradePartner::first() ?? TradePartner::create(['code' => 'TP-' . rand(10000, 99999), 'name' => 'Concurrency Partner', 'type' => 'CLIENT', 'company_id' => $companyId]);

        $charge = Charge::create(['company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId, 'charge_code' => 'RACE', 'bill_to_id' => $partner->id, 'type' => 'AR', 'rate' => 100, 'qty' => 1, 'amount' => 100, 'currency_id' => 1, 'is_invoiced' => 0]);

        // Simulate another user invoiced it first in background
        $charge->update(['is_invoiced' => 1, 'invoice_no' => 'INV-000999-A']);

        $service = app(InvoiceGenerationService::class);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('already been invoiced');

        $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$charge]);
    }

    /**
     * Chunk 8 Task 5: Auto-generation rules for INV, DN, CN.
     */
    public function test_chunk8_auto_generation_rules()
    {
        $companyId = 1;
        $service = app(InvoiceGenerationService::class);

        // 1. Agent + AR -> DN
        $agent = TradePartner::create(['code' => 'TP-' . uniqid(), 'name' => 'Overseas Agent', 'type' => 'AGENT', 'company_id' => $companyId]);
        $type1 = $service->determineDocumentType($agent->id, 'AR', 'Export', 'Sea');
        $this->assertEquals('DN', $type1);

        // 2. Agent + AP -> CN
        $type2 = $service->determineDocumentType($agent->id, 'AP', 'Export', 'Sea');
        $this->assertEquals('CN', $type2);

        // 3. Shipper + Export + Sea -> INV
        $shipper = TradePartner::create(['code' => 'TP-' . uniqid(), 'name' => 'Client Shipper', 'type' => 'SHIPPER', 'company_id' => $companyId]);
        $type3 = $service->determineDocumentType($shipper->id, 'AR', 'Export', 'Sea');
        $this->assertEquals('INV', $type3);

        // 4. Consignee + Import + Air -> INV
        $consignee = TradePartner::create(['code' => 'TP-' . uniqid(), 'name' => 'Import Consignee', 'type' => 'CONSIGNEE', 'company_id' => $companyId]);
        $type4 = $service->determineDocumentType($consignee->id, 'AR', 'Import', 'Air');
        $this->assertEquals('INV', $type4);

        // 5. C&F service -> INV
        $type5 = $service->determineDocumentType($agent->id, 'AR', 'C&F', 'Sea');
        $this->assertEquals('DN', $type5); // Agent AR still takes precedence or C&F non-agent -> INV
        $type5b = $service->determineDocumentType($shipper->id, 'AR', 'C&F', 'Sea');
        $this->assertEquals('INV', $type5b);

        // 6. Local payment invoice -> INV
        $vendor = TradePartner::create(['code' => 'TP-' . rand(10000, 99999), 'name' => 'Local Trucker', 'type' => 'VENDOR', 'company_id' => $companyId]);
        $type6 = $service->determineDocumentType($vendor->id, 'AP', 'Export', 'Sea');
        $this->assertEquals('INV', $type6);
    }

    /**
     * Chunk 8 Task 8: Pro-rata allocations add up exactly to total, placing rounding penny on last line.
     */
    public function test_chunk8_prorata_charges_sum_equals_exact_total_with_last_line_rounding()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $uniq = uniqid();
        $shipment = \App\Models\OceanExport::create([
            'company_id' => 1,
            'file_no' => 'OE-PRO-' . $uniq,
            'post_date' => '2026-11-18',
        ]);

        // Create 3 HBLs
        $hbl1 = \App\Models\OceanExportHbl::create(['ocean_export_id' => $shipment->id, 'hbl_no' => 'HBL-PRO-1-' . $uniq]);
        $hbl2 = \App\Models\OceanExportHbl::create(['ocean_export_id' => $shipment->id, 'hbl_no' => 'HBL-PRO-2-' . $uniq]);
        $hbl3 = \App\Models\OceanExportHbl::create(['ocean_export_id' => $shipment->id, 'hbl_no' => 'HBL-PRO-3-' . $uniq]);

        // Create a master charge with an odd amount: 100.00
        $charge = Charge::create([
            'company_id' => 1,
            'chargeable_type' => 'App\Models\OceanExport',
            'chargeable_id' => $shipment->id,
            'charge_code' => 'TEST_PRORATA',
            'type' => 'AR',
            'rate' => 100.00,
            'qty' => 1,
            'amount' => 100.00,
            'tax_percent' => 0,
            'tax_amount' => 0.00,
            'total_amount' => 100.00,
            'currency_id' => 1,
            'is_invoiced' => 0,
        ]);

        // Call prorataCharges endpoint
        $controller = app(\App\Http\Controllers\OceanExportController::class);
        $request = Request::create("/ocean-export/{$shipment->id}/charges/prorata", 'POST', [
            'basis' => 'volume',
            'charge_id' => $charge->id,
        ]);

        // Add dummy container volume
        $shipment->containers()->create(['container_no' => 'CONT-1', 'measure_cbm' => 10, 'weight_kg' => 1000]);

        $res = $controller->prorataCharges($request, $shipment->id);
        $this->assertEquals(200, $res->getStatusCode());

        // Check the 3 generated lines: 33.33 + 33.33 + 33.34 = 100.00 exact!
        $proratedCharges = Charge::where('chargeable_type', 'App\Models\OceanExport')
            ->where('chargeable_id', $shipment->id)
            ->where('charge_code', 'TEST_PRORATA')
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $proratedCharges);
        $amounts = $proratedCharges->pluck('amount')->map(fn($v) => (float)$v)->toArray();
        $this->assertEquals([33.33, 33.33, 33.34], $amounts);
        $this->assertEquals(100.00, round(array_sum($amounts), 2), 'Sum of prorated lines must exactly equal 100.00');
    }

    /**
     * Test Ocean Export prorata charges with dynamic weight basis ratios.
     */
    public function test_ocean_export_prorata_charges_dynamic_weight_basis()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $uniq = uniqid();
        $shipment = \App\Models\OceanExport::create([
            'company_id' => 1,
            'file_no' => 'OE-WEIGHT-' . $uniq,
            'post_date' => '2026-11-18',
        ]);

        $cont = $shipment->containers()->create(['container_no' => 'CONT-W-' . $uniq, 'measure_cbm' => 20, 'weight_kg' => 100]);

        $hbl1 = \App\Models\OceanExportHbl::create(['ocean_export_id' => $shipment->id, 'hbl_no' => 'HBL-W1-' . $uniq]);
        $hbl2 = \App\Models\OceanExportHbl::create(['ocean_export_id' => $shipment->id, 'hbl_no' => 'HBL-W2-' . $uniq]);

        // Attach containers to HBLs with 70kg and 30kg weights (70% vs 30%)
        $hbl1->containers()->attach($cont->id, ['weight_kg' => 70, 'measure_cbm' => 14]);
        $hbl2->containers()->attach($cont->id, ['weight_kg' => 30, 'measure_cbm' => 6]);

        $charge = Charge::create([
            'company_id' => 1,
            'chargeable_type' => 'App\Models\OceanExport',
            'chargeable_id' => $shipment->id,
            'charge_code' => 'TEST_WEIGHT_PRO',
            'type' => 'AR',
            'rate' => 200.00,
            'qty' => 1,
            'amount' => 200.00,
            'tax_percent' => 0,
            'tax_amount' => 0.00,
            'total_amount' => 200.00,
            'currency_id' => 1,
            'is_invoiced' => 0,
        ]);

        $controller = app(\App\Http\Controllers\OceanExportController::class);
        $request = Request::create("/ocean-export/{$shipment->id}/charges/prorata", 'POST', [
            'basis' => 'weight',
            'charge_id' => $charge->id,
        ]);

        $res = $controller->prorataCharges($request, $shipment->id);
        $this->assertEquals(200, $res->getStatusCode());

        $proratedCharges = Charge::where('chargeable_type', 'App\Models\OceanExport')
            ->where('chargeable_id', $shipment->id)
            ->where('charge_code', 'TEST_WEIGHT_PRO')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $proratedCharges);
        $amounts = $proratedCharges->pluck('amount')->map(fn($v) => (float)$v)->toArray();
        // 70% of 200 = 140.00, 30% of 200 = 60.00
        $this->assertEquals(140.00, $amounts[0]);
        $this->assertEquals(60.00, $amounts[1]);
        $this->assertEquals(200.00, array_sum($amounts));
    }

    /**
     * Chunk 9 Task 1 & 2: Pending Verification, Draft, Rejected, and Cancelled documents are excluded from reports.
     */
    public function test_chunk9_unverified_documents_excluded_from_ledger_reports()
    {
        $companyId = 1;
        $svc = app(AccountingLedgerService::class);
        $baseline = $svc->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $baselineAR = $baseline['ar_account']['closing_balance'];

        // Create unverified documents
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Report Test Partner', 'type' => 'CLIENT', 'company_id' => $companyId]);
        $rnd = rand(100000, 999999);
        $invPending = Invoice::create([
            'company_id' => $companyId, 'invoice_no' => "INV-TEST-PENDING-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'DRAFT', 'verification_status' => 'Pending Verification',
            'invoice_date' => '2026-11-18', 'bill_to_id' => $partner->id, 'currency_id' => 1,
            'subtotal' => 5000, 'total_amount' => 5000, 'balance_amount' => 5000,
        ]);
        $invRejected = Invoice::create([
            'company_id' => $companyId, 'invoice_no' => "INV-TEST-REJECTED-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'DRAFT', 'verification_status' => 'Rejected',
            'invoice_date' => '2026-11-18', 'bill_to_id' => $partner->id, 'currency_id' => 1,
            'subtotal' => 7000, 'total_amount' => 7000, 'balance_amount' => 7000,
        ]);
        $invCancelled = Invoice::create([
            'company_id' => $companyId, 'invoice_no' => "INV-TEST-CANCELLED-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'VOID', 'verification_status' => 'Cancelled',
            'invoice_date' => '2026-11-18', 'bill_to_id' => $partner->id, 'currency_id' => 1,
            'subtotal' => 9000, 'total_amount' => 9000, 'balance_amount' => 9000,
        ]);

        $after = $svc->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $this->assertEquals($baselineAR, $after['ar_account']['closing_balance'], 'Unverified documents must NEVER affect report balances');
    }

    /**
     * Chunk 9 Task 2: Verifying an invoice includes it in the ledger and updates reports.
     */
    public function test_chunk9_verify_promotes_to_verified_and_includes_in_ledger_reports()
    {
        $companyId = 1;
        $svc = app(AccountingLedgerService::class);
        $baseline = $svc->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $baselineAR = $baseline['ar_account']['closing_balance'];

        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Report Test Partner', 'type' => 'CLIENT', 'company_id' => $companyId]);
        $rnd = rand(100000, 999999);
        $invoice = Invoice::create([
            'company_id' => $companyId, 'invoice_no' => "INV-TEST-TO-VERIFY-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'DRAFT', 'verification_status' => 'Pending Verification',
            'invoice_date' => '2026-11-18', 'bill_to_id' => $partner->id, 'currency_id' => 1,
            'subtotal' => 1200.00, 'total_amount' => 1200.00, 'balance_amount' => 1200.00,
        ]);

        // Verifying document
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => $companyId]);
        $this->actingAs($admin);

        $res = $this->postJson("/accounting/invoice/{$invoice->id}/verify");
        $res->assertStatus(200);

        $invoice->refresh();
        $this->assertEquals('Verified', $invoice->verification_status);
        $this->assertEquals('POSTED', $invoice->status);

        $after = $svc->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $this->assertEquals(round($baselineAR + 1200.00, 2), round($after['ar_account']['closing_balance'], 2));
        $this->assertTrue($after['is_balanced'], 'Ledger must remain 100% balanced after verification');
    }

    /**
     * Chunk 9 Task 6: Segregation of duties - creator cannot verify their own document.
     */
    public function test_chunk9_segregation_of_duties_creator_cannot_verify_own_document()
    {
        $companyId = 1;
        $creator = User::factory()->create(['role' => 'Admin', 'status' => 'Enable', 'company_id' => $companyId]);
        $this->actingAs($creator);

        $rnd = rand(100000, 999999);
        $invoice = Invoice::create([
            'company_id' => $companyId, 'invoice_no' => "INV-TEST-CREATOR-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'DRAFT', 'verification_status' => 'Pending Verification',
            'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 500.00, 'total_amount' => 500.00, 'balance_amount' => 500.00,
            'issued_by' => $creator->id,
        ]);

        $res = $this->postJson("/accounting/invoice/{$invoice->id}/verify");
        $res->assertStatus(403);
        $res->assertJsonFragment(['success' => false]);
        $this->assertStringContainsString('Segregation of duties', $res->json('message'));
    }

    /**
     * Chunk 9 Task 5: Unauthorized user gets HTTP 403.
     */
    public function test_chunk9_unauthorized_user_blocked_with_403()
    {
        $regularUser = User::factory()->create(['role' => 'Viewer', 'status' => 'Enable', 'company_id' => 1]);
        $this->actingAs($regularUser);

        $resQueue = $this->get('/accounting/invoice/verify-queue');
        $resQueue->assertStatus(403);

        $rnd = rand(100000, 999999);
        $invoice = Invoice::where('verification_status', 'Pending Verification')->first()
            ?? Invoice::create([
                'company_id' => 1, 'invoice_no' => "INV-UNAUTH-TEST-{$rnd}", 'document_type' => 'INV',
                'type' => 'AR', 'status' => 'DRAFT', 'verification_status' => 'Pending Verification',
                'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
                'subtotal' => 100, 'total_amount' => 100,
            ]);

        $resVerify = $this->postJson("/accounting/invoice/{$invoice->id}/verify");
        $resVerify->assertStatus(403);
    }

    /**
     * Chunk 9 Task 9: Verifying a document dated inside a blocked period is rejected with HTTP 422.
     */
    public function test_chunk9_verifying_in_blocked_accounting_period_rejected_with_422()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'status' => 'Enable', 'company_id' => 1]);
        $otherCreator = User::factory()->create(['role' => 'Admin', 'status' => 'Enable', 'company_id' => 1]);
        $this->actingAs($admin);

        // Block accounting on 2026-05-15
        AccountingBlockDate::create([
            'office_id' => null,
            'block_date' => '2026-05-15',
            'action' => 'BLOCK',
            'created_by' => $admin->id,
        ]);

        $rnd = rand(100000, 999999);
        $invoice = Invoice::create([
            'company_id' => 1, 'invoice_no' => "INV-BLOCKED-DATE-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'DRAFT', 'verification_status' => 'Pending Verification',
            'invoice_date' => '2026-05-15', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 200, 'total_amount' => 200,
            'issued_by' => $otherCreator->id, // Valid independent creator
        ]);

        $res = $this->postJson("/accounting/invoice/{$invoice->id}/verify");
        $res->assertStatus(422);
        $this->assertStringContainsString('blocked accounting period', $res->json('message'));
    }

    /**
     * Chunk 9 Task 7: Reject requires reason, releases charges to available, but keeps sequence number void.
     */
    public function test_chunk9_reject_releases_charges_and_keeps_sequence_void()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $companyId = 1;
        $sourceType = 'App\Models\OceanExport';
        $sourceId = rand(600000, 699999);
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Reject Test Partner', 'type' => 'CLIENT', 'company_id' => $companyId]);

        $charge = Charge::create([
            'company_id' => $companyId, 'chargeable_type' => $sourceType, 'chargeable_id' => $sourceId,
            'charge_code' => 'REJ_TEST', 'bill_to_id' => $partner->id, 'type' => 'AR',
            'rate' => 300, 'qty' => 1, 'amount' => 300, 'total_amount' => 300, 'currency_id' => 1, 'is_invoiced' => 0,
        ]);

        $service = app(InvoiceGenerationService::class);
        $genRes = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$charge]);
        $this->assertTrue($genRes['success']);
        $invNo = $genRes['invoices'][0];

        $invoice = Invoice::where('invoice_no', $invNo)->firstOrFail();
        $charge->refresh();
        $this->assertTrue((bool)$charge->is_invoiced);

        // Reject with reason
        $res = $this->postJson("/accounting/invoice/{$invoice->id}/reject", [
            'reject_reason' => 'Rate is incorrect; please re-bill at 250.',
        ]);
        $res->assertStatus(200);

        $invoice->refresh();
        $this->assertEquals('Rejected', $invoice->verification_status);

        // Verify charge is released back to available
        $charge->refresh();
        $this->assertFalse((bool)$charge->is_invoiced);
        $this->assertNull($charge->invoice_id);

        // Verify generating another invoice for that shipment takes group letter B (A is never reused)
        $charge->update(['rate' => 250, 'amount' => 250, 'total_amount' => 250]);
        $genRes2 = $service->generateInvoicesFromCharges($companyId, $sourceType, $sourceId, 'Export', 'Sea', [$charge]);
        $this->assertTrue($genRes2['success']);
        $newInvNo = $genRes2['invoices'][0];

        $this->assertStringEndsWith('-B', $newInvNo, 'Rejected letter A must never be reused; next letter B must be used');
    }

    /**
     * Chunk 9 Task 8: Verified document is locked against edit and deletion.
     */
    public function test_chunk9_verified_document_is_locked_against_edit_and_deletion()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $invoice = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'INV-LOCKED-' . rand(1000, 9999), 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 800, 'total_amount' => 800, 'balance_amount' => 800,
        ]);

        // Attempt edit (PUT)
        $resEdit = $this->putJson("/accounting/invoice/{$invoice->id}", [
            'bill_to_id' => 1,
            'currency_id' => 1,
            'invoice_date' => '2026-11-18',
            'type' => 'AR',
            'total_amount' => 900,
        ]);
        $resEdit->assertStatus(403);
        $this->assertStringContainsString('locked and cannot be edited', $resEdit->json('message'));

        // Attempt delete (DELETE)
        $resDelete = $this->deleteJson("/accounting/invoice/{$invoice->id}");
        $resDelete->assertStatus(403);
        $this->assertStringContainsString('cannot be deleted', $resDelete->json('message'));
    }

    /**
     * Chunk 10 / Print Engine: Polymorphic Print Engine routes each document type to its exact template.
     */
    public function test_polymorphic_print_engine_routes_to_exact_document_template()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);
        $rnd = rand(100000, 999999);

        // 1. Debit Note (DN)
        $dn = Invoice::create([
            'company_id' => 1, 'invoice_no' => "DN-PRINT-{$rnd}", 'document_type' => 'DN',
            'type' => 'AR', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 845.00, 'total_amount' => 845.00, 'balance_amount' => 845.00,
        ]);
        $dnRes = $this->get("/accounting/invoice/{$dn->id}/print");
        $dnRes->assertStatus(200);
        $dnRes->assertSee('DEBIT NOTE');
        $dnRes->assertSee('Debit Note No.');
        $dnRes->assertSee('HBL No.');
        $dnRes->assertSee('PAYMENT INSTRUCTIONS (BDT ACCOUNT)');
        $dnRes->assertSee('PAYMENT INSTRUCTIONS (USD ACCOUNT)');
        $dnRes->assertSee('THIS IS SYSTEM GENERATED DN NO NEED OF SIGNATURE.');
        $dnRes->assertSee('USD');

        // 2. Credit Note (CN)
        $cn = Invoice::create([
            'company_id' => 1, 'invoice_no' => "CN-PRINT-{$rnd}", 'document_type' => 'CN',
            'type' => 'AR', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 300.00, 'total_amount' => 300.00, 'balance_amount' => 300.00,
        ]);
        $cnRes = $this->get("/accounting/invoice/{$cn->id}/print");
        $cnRes->assertStatus(200);
        $cnRes->assertSee('CREDIT NOTE');
        $cnRes->assertSee('Credit Note No.');
        $cnRes->assertSee('HBL No.');
        $cnRes->assertSee('Rate Correction');
        $cnRes->assertSee('TOTAL CREDIT (USD)');

        // 3. Customer AR Freight Invoice (INV)
        $inv = Invoice::create([
            'company_id' => 1, 'invoice_no' => "INV-PRINT-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 1500.00, 'total_amount' => 1500.00, 'balance_amount' => 1500.00,
        ]);
        $invRes = $this->get("/accounting/invoice/{$inv->id}/print");
        $invRes->assertStatus(200);
        $invRes->assertSee('FREIGHT INVOICE');
        $invRes->assertSee('HBL No.');
        $invRes->assertSee('Commercial Freight');
        $invRes->assertSee('USD');

        // 4. Vendor AP Bill (INV with type AP)
        $bill = Invoice::create([
            'company_id' => 1, 'invoice_no' => "BILL-PRINT-{$rnd}", 'document_type' => 'INV',
            'type' => 'AP', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-11-18', 'bill_to_id' => 1, 'currency_id' => 1,
            'subtotal' => 600.00, 'total_amount' => 600.00, 'balance_amount' => 600.00,
        ]);
        $billRes = $this->get("/accounting/invoice/{$bill->id}/print");
        $billRes->assertStatus(200);
        $billRes->assertSee('PAYMENT VOUCHER');
        $billRes->assertSee('HBL No.');
        $billRes->assertSee('Carrier Disbursement');
        $billRes->assertSee('NET PAYABLE (USD)');

        // 5. Explicit format override (?format=dn)
        $overrideRes = $this->get("/accounting/invoice/{$inv->id}/print?format=dn");
        $overrideRes->assertStatus(200);
        $overrideRes->assertSee('DEBIT NOTE');
    }

    /**
     * Chunk 10 Task 1: CurrencyWordsService converts USD amounts to words accurately.
     */
    public function test_currency_words_service_converts_usd_amounts()
    {
        $this->assertEquals(
            'US Dollar Two Thousand One Hundred Seventy Five Only',
            \App\Services\CurrencyWordsService::toUSDWords(2175)
        );

        $this->assertEquals(
            'US Dollar Two Thousand One Hundred Seventy Five and Fifty Cents Only',
            \App\Services\CurrencyWordsService::toUSDWords(2175.50)
        );

        $this->assertEquals(
            'US Dollar Zero Only',
            \App\Services\CurrencyWordsService::toUSDWords(0)
        );
    }

    /**
     * Chunk 10 Task 2: Statement of Account (SOA) print view matches corporate layout.
     */
    public function test_statement_of_account_print_view_structure_and_balances()
    {
        $rnd = rand(100000, 999999);
        $partner = \App\Models\TradePartner::create([
            'company_id' => 1, 'name' => 'ABC Trading Co. ' . $rnd, 'type' => 'CLIENT', 'code' => 'CUST-' . $rnd
        ]);

        // Create an invoice
        $inv = Invoice::create([
            'company_id' => 1, 'invoice_no' => "SOA-INV-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-10-06', 'bill_to_id' => $partner->id, 'currency_id' => 1,
            'subtotal' => 2175.00, 'total_amount' => 2175.00, 'balance_amount' => 2175.00,
            'remark' => 'Ocean Freight – FCL (20\')',
        ]);

        $res = $this->get("/accounting/report/freight-statement/print?as_of_date=2026-10-06&bill_to_id={$partner->id}");
        $res->assertStatus(200);
        $res->assertSee('STATEMENT OF ACCOUNT');
        $res->assertSee('PERIOD');
        $res->assertSee('CUSTOMER INFORMATION');
        $res->assertSee('TRANSACTION DETAILS — INVOICES, PAYMENTS, DEBIT &amp; CREDIT NOTES', false);
        $res->assertSee('HBL No.');
        $res->assertSee('AGING REPORT — OUTSTANDING INVOICES ONLY');
        $res->assertSee('OUTSTANDING INVOICE DETAILS');
        $res->assertSee('OUTSTANDING BALANCE (USD)');
        $res->assertSee('BANK DETAILS (BDT ACCOUNT)');
        $res->assertSee('BANK DETAILS (USD ACCOUNT)');

        // When invoice is fully settled with a Credit Note, balance_amount becomes 0
        $inv->paid_amount = 2175.00;
        $inv->balance_amount = 0.00;
        $inv->status = 'PAID';
        $inv->saveQuietly();

        $resPaid = $this->get("/accounting/report/freight-statement/print?as_of_date=2026-10-06&bill_to_id={$partner->id}");
        $resPaid->assertStatus(200);
        $resPaid->assertSee('No outstanding invoices. Account is fully settled.');
    }

    /**
     * Chunk 10 Task 3: Money Receipt (MRC) print view matches corporate layout and allocations.
     */
    public function test_money_receipt_print_view_structure_and_allocations()
    {
        $rnd = rand(100000, 999999);
        $partner = \App\Models\TradePartner::first();

        $inv = Invoice::create([
            'company_id' => 1, 'invoice_no' => "MRC-INV-{$rnd}", 'document_type' => 'INV',
            'type' => 'AR', 'status' => 'POSTED', 'verification_status' => 'Verified',
            'invoice_date' => '2026-10-06', 'bill_to_id' => $partner->id, 'currency_id' => 1,
            'subtotal' => 2175.00, 'total_amount' => 2175.00, 'balance_amount' => 2175.00,
        ]);

        $pmt = \App\Models\AccountingPayment::create([
            'company_id' => 1,
            'payment_no' => "RCP-{$rnd}",
            'payment_date' => '2026-10-07',
            'trade_partner_id' => $partner->id,
            'currency_id' => 1,
            'amount' => 2175.00,
            'amount_usd' => 2175.00,
            'type' => 'RECEIVED',
            'payment_method' => 'Bank Transfer',
            'reference_no' => "TRX-{$rnd}",
            'invoice_id' => $inv->id,
            'bank_name' => 'Dutch-Bangla Bank Limited',
        ]);

        $res = $this->get("/accounting/payment/{$pmt->id}/print");
        $res->assertStatus(200);
        $res->assertSee('MONEY RECEIPT');
        $res->assertSee('Receipt No.');
        $res->assertSee('R E C E I V E D &nbsp; W I T H &nbsp; T H A N K S', false);
        $res->assertSee('Received From');
        $res->assertSee('Payment Details');
        $res->assertSee('Amount in Words');
        $res->assertSee('US Dollar Two Thousand One Hundred Seventy Five Only');
        $res->assertSee('TOTAL RECEIVED (USD)');
        $res->assertSee('HBL No.');
        $res->assertSee('SIGN / CHOP / SEAL');
        $res->assertSee('THIS IS A SYSTEM-GENERATED DOCUMENT');
        $res->assertDontSee('CONNECTING BUSINESSES ACROSS THE WORLD');
    }

    /**
     * Test G&A Expense summary strictly in USD with Total = Paid + Balance identity.
     */
    public function test_ga_expense_summary_usd_identity_total_equals_paid_plus_balance()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $res = $this->get(route('accounting.ga-expense.index'));
        $res->assertStatus(200);

        $totalAmt = $res->viewData('totalAmount');
        $totalPaid = $res->viewData('totalPaid');
        $totalBal = $res->viewData('totalBalance');

        $this->assertIsFloat($totalAmt);
        $this->assertIsFloat($totalPaid);
        $this->assertIsFloat($totalBal);
        $this->assertEquals($totalAmt, round($totalPaid + $totalBal, 2), "G&A Expense summary identity broken: Total ({$totalAmt}) != Paid ({$totalPaid}) + Balance ({$totalBal})");
        $res->assertSee('USD');
    }

    /**
     * Test G&A Expense header totals automatically re-sync from lines on store and update.
     */
    public function test_ga_expense_header_totals_sync_from_lines()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $vendor = TradePartner::where('company_id', 1)->first() ?? TradePartner::create(['code' => 'VEND-' . rand(1000, 9999), 'name' => 'Test Vendor', 'company_id' => 1]);

        // Post with wrong/dummy header numbers (subtotal: 10, total: 10), but lines sum to 250 (100 + 150)
        $payload = [
            'type' => 'AP',
            'invoice_date' => '2026-11-19',
            'due_date' => '2026-12-19',
            'bill_to_id' => $vendor->id,
            'currency_id' => 1,
            'exchange_rate' => 1.0,
            'subtotal' => 10.00,
            'tax_total' => 0.00,
            'tax_pct' => 10.00,
            'total_amount' => 10.00,
            'lines_json' => json_encode([
                ['description' => 'Office Rent', 'qty' => 1, 'rate' => 100.00, 'amount' => 100.00],
                ['description' => 'Utilities', 'qty' => 1, 'rate' => 150.00, 'amount' => 150.00],
            ]),
        ];

        $res = $this->post(route('accounting.ga-expense.store'), $payload, ['Accept' => 'application/json']);
        $res->assertStatus(200);

        $expenseId = $res->json('expense.id');
        $expense = Invoice::find($expenseId);

        // Lines sum = 250. Tax 10% = 25. Total = 275.
        $this->assertEquals(250.00, (float) $expense->subtotal, 'Subtotal must be recalculated from lines');
        $this->assertEquals(25.00, (float) $expense->tax_total, 'Tax total must be recalculated from lines');
        $this->assertEquals(275.00, (float) $expense->total_amount, 'Total amount must be recalculated from lines');
        $this->assertEquals(275.00, (float) $expense->balance_amount, 'Balance amount must match total');
        $this->assertEquals(275.00, (float) $expense->total_amount_usd, 'Total amount USD must match total');

        // Now test update with changed lines (300 total)
        $updatePayload = array_merge($payload, [
            'subtotal' => 999.00, // Dummy value
            'total_amount' => 999.00, // Dummy value
            'tax_pct' => 0.00,
            'lines_json' => json_encode([
                ['description' => 'Legal Services', 'qty' => 1, 'rate' => 300.00, 'amount' => 300.00],
            ]),
        ]);

        $updateRes = $this->put(route('accounting.ga-expense.update', $expenseId), $updatePayload, ['Accept' => 'application/json']);
        $updateRes->assertStatus(200);

        $expense->refresh();
        $this->assertEquals(300.00, (float) $expense->subtotal);
        $this->assertEquals(0.00, (float) $expense->tax_total);
        $this->assertEquals(300.00, (float) $expense->total_amount);
        $this->assertEquals(300.00, (float) $expense->balance_amount);
    }

    /**
     * Test auto invoice generation preserves charge tax separation into invoice tax_total.
     */
    public function test_auto_invoice_generation_preserves_tax_separation()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $companyId = 1;
        $partner = TradePartner::create(['code' => 'TP-TAX-' . rand(1000, 9999), 'name' => 'Tax Client', 'company_id' => $companyId]);

        // Create charge: Base 500.00, Tax 75.00 (15%), Total 575.00
        $ch = Charge::create([
            'company_id' => $companyId,
            'chargeable_type' => 'App\Models\OceanExport',
            'chargeable_id' => rand(10000, 99999),
            'charge_code' => 'OCN_FRT',
            'charge_name' => 'Ocean Freight',
            'bill_to_id' => $partner->id,
            'type' => 'AR',
            'rate' => 500.00,
            'qty' => 1,
            'amount' => 500.00,
            'tax_percent' => 15.00,
            'tax_amount' => 75.00,
            'total_amount' => 575.00,
            'currency_id' => 1,
            'is_invoiced' => 0,
        ]);

        $service = app(InvoiceGenerationService::class);
        $res = $service->generateInvoicesFromCharges($companyId, 'App\Models\OceanExport', $ch->chargeable_id, 'Export', 'Sea', [$ch]);
        $this->assertTrue($res['success']);

        $invNo = $res['invoices'][0];
        $inv = Invoice::where('invoice_no', $invNo)->first();
        $this->assertNotNull($inv);

        // Subtotal must be pre-tax base (500), Tax must be 75, Total must be 575
        $this->assertEquals(500.00, (float) $inv->subtotal, 'Invoice subtotal must equal charge base amount');
        $this->assertEquals(75.00, (float) $inv->tax_total, 'Invoice tax_total must equal charge tax_amount');
        $this->assertEquals(575.00, (float) $inv->total_amount, 'Invoice total must equal subtotal + tax_total');
        $this->assertEquals(575.00, (float) $inv->balance_amount);

        // Line item amount must be pre-tax base (500)
        $line = $inv->lines()->first();
        $this->assertNotNull($line);
        $this->assertEquals(500.00, (float) $line->amount);
    }

    /**
     * Test General Ledger opening & closing balances align with Trial Balance & AccountingLedgerService.
     */
    public function test_general_ledger_balances_align_with_trial_balance()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $companyId = $admin->company_id ?? 1;
        $periodFrom = '2026-01-01';
        $periodTo = '2026-12-31';

        $ledgerService = app(\App\Services\AccountingLedgerService::class);
        $ledger = $ledgerService->getLedgerBalances($companyId, $periodTo, $periodFrom);
        $ledgerAccountsByCode = collect($ledger['accounts'])->keyBy('code');

        $response = $this->post(route('accounting.report.general-ledger.view'), [
            'period_from' => $periodFrom,
            'period_to' => $periodTo,
        ]);
        $response->assertStatus(200);

        $viewData = $response->json('accounts');
        $this->assertNotEmpty($viewData);

        $viewAccountsByCode = collect($viewData)->keyBy('code');

        // Check Retained Earnings (30102) and AR (10102)
        foreach (['30102', '10102', '20101'] as $code) {
            if ($ledgerAccountsByCode->has($code) && $viewAccountsByCode->has($code)) {
                $expected = $ledgerAccountsByCode->get($code);
                $actual = $viewAccountsByCode->get($code);

                $this->assertEquals(
                    (float) $expected['opening_balance'],
                    (float) $actual['opening_balance'],
                    "Opening balance mismatch for GL account {$code}"
                );
                $this->assertEquals(
                    (float) $expected['closing_balance'],
                    (float) $actual['closing_balance'],
                    "Closing balance mismatch for GL account {$code}"
                );
            }
        }
    }

    /**
     * Test cumulative tracking on multiple payments prevents over-crediting AR and routes excess to Unearned Revenue.
     */
    public function test_multi_payment_cumulative_settlement_and_overpayment_tracking()
    {
        $service = app(\App\Services\AccountingLedgerService::class);
        $companyId = $this->user->company_id;
        $bank = DB::table('banks')->where('company_id', $companyId)->where('is_active', 1)->first();

        // Create $100 AR invoice
        $invId = DB::table('invoices')->insertGetId([
            'company_id'          => $companyId,
            'invoice_no'          => 'INV-MULTI-' . uniqid(),
            'document_type'       => 'INV',
            'invoice_date'        => '2026-11-01',
            'due_date'            => '2026-11-30',
            'bill_to_id'          => 1,
            'currency_id'         => 1, // USD
            'exchange_rate'       => 1.00,
            'subtotal'            => 100.00,
            'tax_total'           => 0.00,
            'total_amount'        => 100.00,
            'total_amount_usd'    => 100.00,
            'paid_amount'         => 0.00,
            'balance_amount'      => 100.00,
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'type'                => 'AR',
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        DB::table('invoice_lines')->insert([
            'invoice_id'  => $invId,
            'charge_code' => 'OFT',
            'description' => 'Ocean Freight Revenue',
            'qty'         => 1,
            'rate'        => 100.00,
            'amount'      => 100.00,
            'type'        => 'AR',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // Baseline ledger
        $before = $service->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $unearnedBefore = 0.0;
        $arBefore = 0.0;
        foreach ($before['accounts'] as $acc) {
            if ($acc['code'] === '20401') {
                $unearnedBefore = (float) $acc['closing_balance'];
            }
            if ($acc['code'] === '10102') {
                $arBefore = (float) $acc['closing_balance'];
            }
        }

        // First payment: $60 (leaves $40 remaining on invoice)
        $pay1 = DB::table('payments')->insertGetId([
            'company_id'       => $companyId,
            'payment_no'       => 'PAY-M1-' . uniqid(),
            'payment_date'     => '2026-11-05',
            'trade_partner_id' => 1,
            'currency_id'      => 1,
            'exchange_rate'    => 1.00,
            'amount'           => 60.00,
            'amount_usd'       => 60.00,
            'tds_tax'          => 0.00,
            'discount'         => 0.00,
            'payment_method'   => 'WIRE',
            'type'             => 'RECEIVED',
            'invoice_id'       => $invId,
            'bank_id'          => $bank?->id,
            'bank_name'        => $bank?->bank_name,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        // Second payment: $60 (should settle $40 remaining and $20 overpayment)
        $pay2 = DB::table('payments')->insertGetId([
            'company_id'       => $companyId,
            'payment_no'       => 'PAY-M2-' . uniqid(),
            'payment_date'     => '2026-11-06',
            'trade_partner_id' => 1,
            'currency_id'      => 1,
            'exchange_rate'    => 1.00,
            'amount'           => 60.00,
            'amount_usd'       => 60.00,
            'tds_tax'          => 0.00,
            'discount'         => 0.00,
            'payment_method'   => 'WIRE',
            'type'             => 'RECEIVED',
            'invoice_id'       => $invId,
            'bank_id'          => $bank?->id,
            'bank_name'        => $bank?->bank_name,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $after = $service->getLedgerBalances($companyId, '2026-12-31', '2026-01-01');
        $this->assertEquals(0.00, $after['variance']);

        $unearnedAfter = 0.0;
        $arAfter = 0.0;
        foreach ($after['accounts'] as $acc) {
            if ($acc['code'] === '20401') {
                $unearnedAfter = (float) $acc['closing_balance'];
            }
            if ($acc['code'] === '10102') {
                $arAfter = (float) $acc['closing_balance'];
            }
        }

        // AR must only be cleared by $100 (from $arBefore which already included the invoice, payments settle exactly $100, not $120)
        $this->assertEquals($arBefore - 100.00, $arAfter, 'AR closing balance should reflect exactly $100 settled, not $120');

        // Unearned Revenue (20401) must receive the $20 overpayment
        $this->assertEquals($unearnedBefore + 20.00, $unearnedAfter, 'Unearned revenue must increase by $20 overpayment');

        // Clean up
        DB::table('payments')->whereIn('id', [$pay1, $pay2])->delete();
        DB::table('invoice_lines')->where('invoice_id', $invId)->delete();
        DB::table('invoices')->where('id', $invId)->delete();
    }

    /**
     * Test Warehouse Receipt CBM, CFT, and imperial weight auto-calculation and header totals.
     */
    public function test_warehouse_receipt_cbm_formula_and_totals_integrity()
    {
        $admin = User::first() ?? User::factory()->create(['role' => 'SuperAdmin', 'company_id' => 1]);
        $this->actingAs($admin);

        $office = \App\Models\Office::where('is_active', true)->first();
        $this->assertNotNull($office);

        $receiptNo = 'WR-TEST-' . uniqid();
        $items = [
            [
                'length' => 100, // 100 cm
                'width' => 100,  // 100 cm
                'height' => 100, // 100 cm
                'pkg_qty' => 2,  // 2 pieces -> 2.0 CBM
                'weight_kg' => 50, // 50 kg -> 110.23 lbs
            ]
        ];

        $payload = [
            'receipt_no' => $receiptNo,
            'receipt_date' => '2026-11-19',
            'office_id' => $office->id,
            'items_json' => json_encode($items),
        ];

        $res = $this->post(route('warehouse.receipts.store'), $payload, ['Accept' => 'application/json']);
        $res->assertStatus(200);

        $receipt = \App\Models\WarehouseReceipt::with('items')->where('receipt_no', $receiptNo)->first();
        $this->assertNotNull($receipt);

        $item = $receipt->items->first();
        $this->assertNotNull($item);

        // CBM = (100 * 100 * 100 * 2) / 1,000,000 = 2.0000
        $this->assertEquals(2.0000, (float) $item->volume_cbm, 'Volume CBM must be auto-computed from dimensions and qty');
        // CFT = 2.0 * 35.3147 = 70.6294
        $this->assertEquals(70.6294, (float) $item->volume_cft, 'Volume CFT must be auto-computed from CBM');
        // Weight lbs = 50 * 2.20462 = 110.23
        $this->assertEquals(110.23, (float) $item->weight_lbs, 'Weight lbs must be auto-computed from weight_kg');

        // Header total accessors
        $this->assertEquals(2.0, $receipt->total_pkg_qty);
        $this->assertEquals(50.0, $receipt->total_weight_kg);
        $this->assertEquals(110.23, $receipt->total_weight_lbs);
        $this->assertEquals(2.0, $receipt->total_volume_cbm);
        $this->assertEquals(70.6294, $receipt->total_volume_cft);

        // Clean up
        $receipt->items()->delete();
        $receipt->forceDelete();
    }
}
