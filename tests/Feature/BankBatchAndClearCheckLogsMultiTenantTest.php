<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\BankBatchLog;
use App\Models\ClearCheckExcelLog;
use Illuminate\Support\Facades\DB;

class BankBatchAndClearCheckLogsMultiTenantTest extends TestCase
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
            DB::purge('sqlite');
            DB::purge('mysql');
            DB::reconnect('mysql');
        }

        $this->company1 = Company::firstOrCreate(
            ['name' => 'Company One Bank Logs'],
            ['subdomain' => 'c1banklogs', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Bank Logs'],
            ['subdomain' => 'c2banklogs', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_banklogs@fms.com'],
            [
                'name' => 'Admin C1 BankLogs',
                'password' => bcrypt('password123'),
                'company_id' => $this->company1->id,
                'status' => 'Enable',
            ]
        );
        $this->user1->update(['company_id' => $this->company1->id, 'status' => 'Enable']);

        $this->user2 = User::firstOrCreate(
            ['email' => 'admin_c2_banklogs@fms.com'],
            [
                'name' => 'Admin C2 BankLogs',
                'password' => bcrypt('password123'),
                'company_id' => $this->company2->id,
                'status' => 'Enable',
            ]
        );
        $this->user2->update(['company_id' => $this->company2->id, 'status' => 'Enable']);
    }

    public function test_bank_batch_logs_are_isolated_per_tenant()
    {
        $log1 = BankBatchLog::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'user_id' => $this->user1->id,
            'operation_type' => 'Deposit',
            'post_date' => now()->toDateString(),
            'total_amount' => 1500.00,
            'payment_count' => 2,
        ]);

        $log2 = BankBatchLog::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'user_id' => $this->user2->id,
            'operation_type' => 'Clear Check',
            'post_date' => now()->toDateString(),
            'total_amount' => 9999.00,
            'payment_count' => 5,
        ]);

        // User 1 requests log list
        $res1 = $this->actingAs($this->user1)
            ->postJson(route('accounting.bank.batch-process.log'));

        $res1->assertStatus(200);
        $ids1 = collect($res1->json('logs'))->pluck('id')->toArray();
        $this->assertContains($log1->id, $ids1);
        $this->assertNotContains($log2->id, $ids1);

        // User 2 requests log list
        $res2 = $this->actingAs($this->user2)
            ->postJson(route('accounting.bank.batch-process.log'));

        $res2->assertStatus(200);
        $ids2 = collect($res2->json('logs'))->pluck('id')->toArray();
        $this->assertContains($log2->id, $ids2);
        $this->assertNotContains($log1->id, $ids2);
    }

    public function test_cross_tenant_bank_batch_log_detail_idor_is_blocked()
    {
        $c2Log = BankBatchLog::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'user_id' => $this->user2->id,
            'operation_type' => 'Deposit',
            'post_date' => now()->toDateString(),
            'total_amount' => 7700.00,
            'payment_count' => 3,
        ]);

        // User 1 attempts to query Company 2's bank batch log details
        $res = $this->actingAs($this->user1)
            ->postJson(route('accounting.bank.batch-process.log-detail'), [
                'log_id' => $c2Log->id,
            ]);

        // Must be rejected by tenant-scoped validation (HTTP 422)
        $res->assertStatus(422);
    }

    public function test_clear_check_excel_logs_are_isolated_per_tenant()
    {
        $log1 = ClearCheckExcelLog::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'user_id' => $this->user1->id,
            'file_name' => 'c1_checks.xlsx',
            'bank_name' => 'Chase C1',
            'clear_date' => now()->toDateString(),
            'total_amount' => 2500.00,
            'matched_count' => 1,
        ]);

        $log2 = ClearCheckExcelLog::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'user_id' => $this->user2->id,
            'file_name' => 'c2_checks_secret.xlsx',
            'bank_name' => 'Wells Fargo C2',
            'clear_date' => now()->toDateString(),
            'total_amount' => 88000.00,
            'matched_count' => 10,
        ]);

        // User 1 requests history
        $res1 = $this->actingAs($this->user1)
            ->postJson(route('accounting.bank.clear-check-excel.history'));

        $res1->assertStatus(200);
        $ids1 = collect($res1->json('logs'))->pluck('id')->toArray();
        $this->assertContains($log1->id, $ids1);
        $this->assertNotContains($log2->id, $ids1);

        // User 2 requests history
        $res2 = $this->actingAs($this->user2)
            ->postJson(route('accounting.bank.clear-check-excel.history'));

        $res2->assertStatus(200);
        $ids2 = collect($res2->json('logs'))->pluck('id')->toArray();
        $this->assertContains($log2->id, $ids2);
        $this->assertNotContains($log1->id, $ids2);
    }

    public function test_cross_tenant_clear_check_excel_log_detail_idor_is_blocked()
    {
        $c2Log = ClearCheckExcelLog::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'user_id' => $this->user2->id,
            'file_name' => 'c2_confidential.xlsx',
            'bank_name' => 'Bank of America C2',
            'clear_date' => now()->toDateString(),
            'total_amount' => 45000.00,
            'matched_count' => 4,
        ]);

        // User 1 attempts to query Company 2's clear check excel log details
        $res = $this->actingAs($this->user1)
            ->postJson(route('accounting.bank.clear-check-excel.log-detail'), [
                'log_id' => $c2Log->id,
            ]);

        // Must be rejected by tenant-scoped validation (HTTP 422)
        $res->assertStatus(422);
    }
}
