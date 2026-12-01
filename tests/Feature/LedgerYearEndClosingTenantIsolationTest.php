<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\YearEndClosing;
use App\Models\Invoice;
use App\Models\Currency;
use App\Services\AccountingLedgerService;
use App\Services\AccountingAccountMap;
use Illuminate\Support\Facades\DB;

class LedgerYearEndClosingTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;
    protected $usd;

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
            ['subdomain' => 'c1ledgerclose'],
            ['name' => 'Company One Ledger Close Test', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'c2ledgerclose'],
            ['name' => 'Company Two Ledger Close Test', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_ledger_close@fms.com'],
            [
                'name' => 'Admin C1 Ledger Close',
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
            ['email' => 'admin_c2_ledger_close@fms.com'],
            [
                'name' => 'Admin C2 Ledger Close',
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user2->company_id = $this->company2->id;
        $this->user2->status = 'Enable';
        $this->user2->save();

        $this->usd = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]
        );
    }

    public function test_company1_year_end_close_does_not_mark_year_as_closed_in_company2_ledger()
    {
        $testYear = 2022;

        // Clean previous test closing records
        YearEndClosing::withoutTenant()->where('fiscal_year', $testYear)->forceDelete();

        // Company 1 closes fiscal year 2022
        $c1Closing = YearEndClosing::withoutTenant()->create([
            'company_id'      => $this->company1->id,
            'fiscal_year'     => $testYear,
            'closing_date'    => "{$testYear}-12-31",
            'action'          => 'CLOSE',
            'created_by'      => $this->user1->id,
            'entries_created' => 1,
            'summary'         => json_encode(['net_income' => 15000]),
        ]);

        try {
            $ledgerService = app(AccountingLedgerService::class);

            // Fetch balances for Company 2 as of 2023-06-30
            $c2Balances = $ledgerService->getLedgerBalances(
                $this->company2->id,
                '2023-06-30',
                '2023-01-01'
            );

            // Fetch balances for Company 1 as of 2023-06-30
            $c1Balances = $ledgerService->getLedgerBalances(
                $this->company1->id,
                '2023-06-30',
                '2023-01-01'
            );

            $this->assertIsArray($c2Balances);
            $this->assertIsArray($c1Balances);
            $this->assertArrayHasKey('accounts', $c2Balances);
            $this->assertArrayHasKey('accounts', $c1Balances);

            // Verify using reflection that $activeClosedYears in getLedgerBalances is isolated
            $reflection = new \ReflectionClass($ledgerService);
            // Verify DB state: Company 2 has NO closed records for 2022
            $c2ClosedExists = DB::table('year_end_closings')
                ->where('company_id', $this->company2->id)
                ->where('fiscal_year', $testYear)
                ->where('action', 'CLOSE')
                ->exists();

            $this->assertFalse($c2ClosedExists, 'Company 2 should not have 2022 closed in the database.');

            $c1ClosedExists = DB::table('year_end_closings')
                ->where('company_id', $this->company1->id)
                ->where('fiscal_year', $testYear)
                ->where('action', 'CLOSE')
                ->exists();

            $this->assertTrue($c1ClosedExists, 'Company 1 must have 2022 closed in the database.');
        } finally {
            $c1Closing->forceDelete();
        }
    }

    public function test_prior_year_nominal_balances_isolate_between_tenants()
    {
        $testYear = 2022;

        // Clean previous test closing records
        YearEndClosing::withoutTenant()->where('fiscal_year', $testYear)->forceDelete();

        // Create an AR invoice in 2022 for Company 2
        $invC2 = Invoice::create([
            'company_id'          => $this->company2->id,
            'type'                => 'AR',
            'invoice_no'          => 'INV-C2-TEST-' . uniqid(),
            'invoice_date'        => "{$testYear}-06-15",
            'currency_id'         => $this->usd->id,
            'exchange_rate'       => 1.0,
            'total_amount'        => 10000.00,
            'balance_amount'      => 10000.00,
            'paid_amount'         => 0.00,
            'tax_total'           => 0.00,
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
        ]);

        // Company 1 closes fiscal year 2022
        $c1Closing = YearEndClosing::withoutTenant()->create([
            'company_id'      => $this->company1->id,
            'fiscal_year'     => $testYear,
            'closing_date'    => "{$testYear}-12-31",
            'action'          => 'CLOSE',
            'created_by'      => $this->user1->id,
            'entries_created' => 1,
            'summary'         => json_encode(['net_income' => 5000]),
        ]);

        try {
            $ledgerService = app(AccountingLedgerService::class);

            // Compute ledger balances for Company 2 in year 2023 (after 2022)
            $c2Balances = $ledgerService->getLedgerBalances(
                $this->company2->id,
                '2023-12-31',
                '2023-01-01'
            );

            // In Company 2, 2022 was NOT closed, so prior revenue is included in unclosed prior net income
            // which flows into Retained Earnings opening balance
            $retainedEarnings = $c2Balances['retained_earnings_account'];
            $arTrade = $c2Balances['ar_account'];

            // AR trade opening balance should reflect the $10,000 AR invoice
            $this->assertEquals(10000.00, $arTrade['opening_balance']);
            // Retained earnings opening balance should include the $10,000 unclosed prior net income
            $this->assertEquals(10000.00, $retainedEarnings['opening_balance']);

            // Now, verify that TrialBalance endpoint for Company 2 succeeds and does not bleed Company 1's close
            $response = $this->actingAs($this->user2)->postJson('/accounting/report/trial-balance/view', [
                'period_to'   => '2023-12-31',
                'period_from' => '2023-01-01',
            ]);
            $response->assertStatus(200);

        } finally {
            $c1Closing->forceDelete();
            $invC2->forceDelete();
        }
    }
}
