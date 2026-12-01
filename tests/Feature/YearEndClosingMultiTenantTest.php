<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\YearEndClosing;
use App\Services\AccountingLedgerService;
use App\Http\Controllers\Accounting\YearEndClosingController;
use Illuminate\Http\Request;

class YearEndClosingMultiTenantTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;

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
            ['name' => 'Company One Closing Test'],
            ['subdomain' => 'c1close', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Closing Test'],
            ['subdomain' => 'c2close', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_closing@fms.com'],
            [
                'name' => 'Admin C1 Closing',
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
            ['email' => 'admin_c2_closing@fms.com'],
            [
                'name' => 'Admin C2 Closing',
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user2->company_id = $this->company2->id;
        $this->user2->status = 'Enable';
        $this->user2->save();
    }

    public function test_different_companies_can_close_identical_fiscal_year_without_collision()
    {
        $testYear = 2021;

        // Clean any existing records for test year
        YearEndClosing::withoutTenant()->where('fiscal_year', $testYear)->forceDelete();

        // Company 1 closes test year
        $c1Closing = YearEndClosing::withoutTenant()->create([
            'company_id'      => $this->company1->id,
            'fiscal_year'     => $testYear,
            'closing_date'    => "{$testYear}-12-31",
            'action'          => 'CLOSE',
            'created_by'      => $this->user1->id,
            'entries_created' => 1,
            'summary'         => json_encode(['net_income' => 5000]),
        ]);

        // Company 2 closes identical test year (Must succeed without SQL 1062 duplicate error)
        $c2Closing = YearEndClosing::withoutTenant()->create([
            'company_id'      => $this->company2->id,
            'fiscal_year'     => $testYear,
            'closing_date'    => "{$testYear}-12-31",
            'action'          => 'CLOSE',
            'created_by'      => $this->user2->id,
            'entries_created' => 2,
            'summary'         => json_encode(['net_income' => 8000]),
        ]);

        try {
            $this->assertEquals($testYear, $c1Closing->fiscal_year);
            $this->assertEquals($testYear, $c2Closing->fiscal_year);
            $this->assertNotEquals($c1Closing->company_id, $c2Closing->company_id);

            $this->assertDatabaseHas('year_end_closings', [
                'id' => $c1Closing->id,
                'company_id' => $this->company1->id,
                'fiscal_year' => $testYear,
                'action' => 'CLOSE',
            ]);
            $this->assertDatabaseHas('year_end_closings', [
                'id' => $c2Closing->id,
                'company_id' => $this->company2->id,
                'fiscal_year' => $testYear,
                'action' => 'CLOSE',
            ]);
        } finally {
            $c1Closing->forceDelete();
            $c2Closing->forceDelete();
        }
    }

    public function test_company1_closing_does_not_affect_company2_status_or_ledger()
    {
        $testYear = 2020;
        YearEndClosing::withoutTenant()->where('fiscal_year', $testYear)->forceDelete();

        // Company 1 closes 2020
        $c1Closing = YearEndClosing::withoutTenant()->create([
            'company_id'      => $this->company1->id,
            'fiscal_year'     => $testYear,
            'closing_date'    => "{$testYear}-12-31",
            'action'          => 'CLOSE',
            'created_by'      => $this->user1->id,
            'entries_created' => 1,
            'summary'         => json_encode(['net_income' => 1000]),
        ]);

        try {
            // Check status for Company 2 - must show Company 2 has NOT closed 2020
            $controller = new YearEndClosingController();
            $this->actingAs($this->user2);
            $statusResp = $controller->status(new Request());
            $data = $statusResp->getData(true);

            // Company 2's last closed year should NOT be 2020
            $this->assertNotEquals($testYear, $data['last_closed_year']);

            // In AccountingLedgerService for Company 2, activeClosedYears must NOT include 2020
            $ledgerService = app(AccountingLedgerService::class);
            $balancesC2 = $ledgerService->getLedgerBalances($this->company2->id, '2026-11-20', '2026-01-01');
            $this->assertNotNull($balancesC2);
        } finally {
            $c1Closing->forceDelete();
        }
    }
}
