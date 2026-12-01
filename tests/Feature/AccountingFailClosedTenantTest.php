<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\Invoice;
use App\Models\TradePartner;
use App\Models\Currency;
use App\Models\AccountingJournal;
use Illuminate\Support\Facades\DB;

class AccountingFailClosedTenantTest extends TestCase
{
    protected $companyA;
    protected $companyB;
    protected $userA;
    protected $userB;
    protected $userNoCompany;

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

        $this->companyA = Company::firstOrCreate(
            ['subdomain' => 'acct-scope-a'],
            ['name' => 'Acct Scope A Corp', 'status' => 'active', 'is_active' => true]
        );

        $this->companyB = Company::firstOrCreate(
            ['subdomain' => 'acct-scope-b'],
            ['name' => 'Acct Scope B Corp', 'status' => 'active', 'is_active' => true]
        );

        $this->userA = User::firstOrCreate(
            ['email' => 'acct_user_a@test.com'],
            [
                'name' => 'Acct User A',
                'password' => bcrypt('secret123'),
                'role' => 'Accountant',
                'company_id' => $this->companyA->id,
                'status' => 'Enable',
            ]
        );

        $this->userB = User::firstOrCreate(
            ['email' => 'acct_user_b@test.com'],
            [
                'name' => 'Acct User B',
                'password' => bcrypt('secret123'),
                'role' => 'Accountant',
                'company_id' => $this->companyB->id,
                'status' => 'Enable',
            ]
        );

        $this->userNoCompany = User::firstOrCreate(
            ['email' => 'acct_user_orphan@test.com'],
            [
                'name' => 'Orphan User',
                'password' => bcrypt('secret123'),
                'role' => 'Accountant',
                'company_id' => null,
                'status' => 'Enable',
            ]
        );
    }

    public function test_user_without_company_fails_closed_with_403_on_accounting_reports()
    {
        // Calling aging report index as orphan user -> must 403
        $res = $this->actingAs($this->userNoCompany)->get('/accounting/aging-report');
        $res->assertStatus(403);

        // Calling income statement index as orphan user -> must 403
        $res2 = $this->actingAs($this->userNoCompany)->get(route('accounting.report.income-statement'));
        $res2->assertStatus(403);

        // Calling general ledger index as orphan user -> must 403
        $res3 = $this->actingAs($this->userNoCompany)->get('/accounting/general-ledger');
        $res3->assertStatus(403);
    }

    public function test_income_statement_is_strictly_tenant_isolated_with_zero_leakage()
    {
        $usd = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
        $clientA = TradePartner::firstOrCreate(
            ['company_id' => $this->companyA->id, 'code' => 'CL-ACCT-A'],
            ['name' => 'Client A Acct', 'type' => 'CLIENT', 'status' => 'BUSINESS']
        );

        // Create a verified AR invoice of $50,000 for Company A
        $invA = Invoice::create([
            'company_id' => $this->companyA->id,
            'bill_to_id' => $clientA->id,
            'invoice_no' => 'INV-ACCT-A-' . uniqid(),
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'invoice_date' => now()->toDateString(),
            'currency_id' => $usd->id,
            'total_amount' => 50000.00,
            'total_amount_usd' => 50000.00,
        ]);

        // Request Income Statement as User B
        $res = $this->actingAs($this->userB)->postJson(route('accounting.report.income-statement.view'), [
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
        ]);

        $res->assertStatus(200);
        // Company B's income statement must NOT reflect Company A's $50,000 revenue
        $this->assertEquals(0.0, (float)$res->json('total_revenue'));
        $this->assertEquals(0.0, (float)$res->json('net_income'));

        $invA->forceDelete();
    }

    public function test_journal_list_is_strictly_tenant_isolated()
    {
        // Company A journal entry
        $journalA = AccountingJournal::create([
            'company_id' => $this->companyA->id,
            'entry_no' => 'JV-ISO-A-' . uniqid(),
            'entry_date' => now()->toDateString(),
            'status' => 'POSTED',
            'description' => 'Secret Company A Adjustments',
            'created_by' => $this->userA->id,
        ]);

        // As User B, request journal entries
        $res = $this->actingAs($this->userB)->getJson(route('accounting.journal.list'));
        $res->assertStatus(200);

        $entryNos = collect($res->json('data'))->pluck('entry_no')->toArray();
        $this->assertNotContains($journalA->entry_no, $entryNos);

        // As User B, direct-ID show on Company A's journal entry must 404
        $showRes = $this->actingAs($this->userB)->getJson(route('accounting.journal.show', $journalA->id));
        $this->assertEquals(404, $showRes->status());

        $journalA->forceDelete();
    }
}
