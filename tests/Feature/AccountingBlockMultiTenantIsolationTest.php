<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Office;
use App\Models\Currency;
use App\Models\AccountingBlockDate;
use App\Models\AccountingBlockHistory;
use App\Models\AccountingJournal;
use App\Models\GlAccount;
use Illuminate\Support\Facades\DB;

class AccountingBlockMultiTenantIsolationTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;
    protected $office1;
    protected $office2;
    protected $usd;
    protected $glAccount1;
    protected $glAccount2;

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
            ['subdomain' => 'c1accblock'],
            ['name' => 'Company One Accounting Block Test', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['subdomain' => 'c2accblock'],
            ['name' => 'Company Two Accounting Block Test', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_accblock@fms.com'],
            [
                'name' => 'Admin C1 AccBlock',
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
            ['email' => 'admin_c2_accblock@fms.com'],
            [
                'name' => 'Admin C2 AccBlock',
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

        $this->office1 = Office::firstOrCreate(
            ['code' => 'TEST-OFF-1'],
            ['name' => 'Test Office 1', 'is_active' => true]
        );

        $this->office2 = Office::firstOrCreate(
            ['code' => 'TEST-OFF-2'],
            ['name' => 'Test Office 2', 'is_active' => true]
        );

        $this->glAccount1 = GlAccount::firstOrCreate(
            ['code' => '10101'],
            ['name' => 'CASH ON HAND', 'type' => 'debit']
        );

        $this->glAccount2 = GlAccount::firstOrCreate(
            ['code' => '30101'],
            ['name' => 'PAID-IN CAPITAL', 'type' => 'credit']
        );
    }

    public function test_company1_accounting_block_does_not_block_company2()
    {
        $blockDate = '2025-06-30';
        $targetDate = '2025-05-15';

        // Clear any previous block dates for these test companies
        AccountingBlockDate::withoutTenant()
            ->whereIn('company_id', [$this->company1->id, $this->company2->id])
            ->forceDelete();

        // Company 1 blocks all offices globally before 2025-06-30
        $this->actingAs($this->user1);
        $response1 = $this->postJson('/accounting/journal/block/apply', [
            'office_id'  => null,
            'action'     => 'BLOCK',
            'block_date' => $blockDate,
        ]);
        $response1->assertStatus(200);

        // Verify the database record has company1->id
        $this->assertDatabaseHas('accounting_block_dates', [
            'company_id' => $this->company1->id,
            'office_id'  => null,
            'action'     => 'BLOCK',
            'block_date' => $blockDate,
        ]);

        // Check isDateBlocked directly
        $this->assertTrue(
            AccountingBlockDate::isDateBlocked($targetDate, null, $this->company1->id),
            'Date should be blocked for Company 1'
        );

        $this->assertFalse(
            AccountingBlockDate::isDateBlocked($targetDate, null, $this->company2->id),
            'Date should NOT be blocked for Company 2'
        );

        // When acting as User 2 (Company 2), isDateBlocked without company param defaults to Company 2
        $this->actingAs($this->user2);
        $this->assertFalse(
            AccountingBlockDate::isDateBlocked($targetDate),
            'Date should NOT be blocked when authenticated as Company 2'
        );

        // When acting as User 1 (Company 1), isDateBlocked without company param defaults to Company 1
        $this->actingAs($this->user1);
        $this->assertTrue(
            AccountingBlockDate::isDateBlocked($targetDate),
            'Date should be blocked when authenticated as Company 1'
        );
    }

    public function test_company1_block_prevents_c1_transaction_but_allows_c2_transaction()
    {
        $blockDate = '2025-06-30';
        $targetDate = '2025-05-15';

        // Clear existing block dates
        AccountingBlockDate::withoutTenant()
            ->whereIn('company_id', [$this->company1->id, $this->company2->id])
            ->forceDelete();

        // Company 1 blocks period
        AccountingBlockDate::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'office_id'  => null,
            'action'     => 'BLOCK',
            'block_date' => $blockDate,
            'created_by' => $this->user1->id,
        ]);

        $payload = [
            'entry_date'  => $targetDate,
            'description' => 'Test Transaction',
            'lines'       => [
                [
                    'gl_account_id' => $this->glAccount1->id,
                    'local_debit'   => 500,
                    'local_credit'  => 0,
                    'currency_id'   => $this->usd->id,
                ],
                [
                    'gl_account_id' => $this->glAccount2->id,
                    'local_debit'   => 0,
                    'local_credit'  => 500,
                    'currency_id'   => $this->usd->id,
                ],
            ],
        ];

        // 1. Company 1 user attempting to post journal in blocked period must be rejected with 403
        $this->actingAs($this->user1);
        $respC1 = $this->postJson('/accounting/journal/entry/store', $payload);
        $respC1->assertStatus(403);
        $this->assertStringContainsString('Access Control', $respC1->json('message'));

        // 2. Company 2 user attempting to post identical journal date must succeed with 200
        $this->actingAs($this->user2);
        $respC2 = $this->postJson('/accounting/journal/entry/store', $payload);
        $respC2->assertStatus(200);
        $this->assertTrue($respC2->json('success'));

        // Cleanup created journal
        if ($entryId = $respC2->json('entry_id')) {
            AccountingJournal::withoutTenant()->where('id', $entryId)->forceDelete();
        }
    }

    public function test_accounting_block_history_is_tenant_isolated()
    {
        AccountingBlockHistory::withoutTenant()
            ->whereIn('company_id', [$this->company1->id, $this->company2->id])
            ->forceDelete();

        // Company 1 blocks period
        $this->actingAs($this->user1);
        $this->postJson('/accounting/journal/block/apply', [
            'office_id'  => null,
            'action'     => 'BLOCK',
            'block_date' => '2025-12-31',
        ])->assertStatus(200);

        // Company 1 can see their history
        $c1HistoryCount = AccountingBlockHistory::where('company_id', $this->company1->id)->count();
        $this->assertGreaterThan(0, $c1HistoryCount);

        // Company 2 user must see 0 history records due to TenantScope
        $this->actingAs($this->user2);
        $c2VisibleHistory = AccountingBlockHistory::count();
        $this->assertEquals(0, $c2VisibleHistory, 'Company 2 must not see Company 1 accounting block history.');
    }
}
