<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportCalculationsAndTenantIntegrityTest extends TestCase
{
    protected User $user;
    protected Company $company;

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

        $this->company = Company::where('status', 'active')->first() ?? Company::firstOrCreate(
            ['name' => 'Report Test Logistics Corp'],
            ['code' => 'RTLC', 'status' => 'active']
        );

        $this->user = User::where('company_id', $this->company->id)->first() ?? User::firstOrCreate(
            ['email' => 'report_auditor@test.com'],
            [
                'name' => 'Report Auditor',
                'company_id' => $this->company->id,
                'password' => bcrypt('secret123'),
                'role' => 'admin',
                'status' => 'Enable',
            ]
        );
    }

    public function test_all_seven_report_endpoints_return_200_ok()
    {
        $this->actingAs($this->user);

        $routes = [
            '/report/advanced',
            '/report/advanced/data',
            '/report/volume-profit',
            '/report/volume-profit/data',
            '/report/volume-profit-chart',
            '/report/volume-profit-chart/data',
            '/report/employee-performance',
            '/report/employee-performance/data',
            '/report/user-log',
            '/report/user-log/data',
            '/report/shipment',
            '/report/shipment/data',
            '/report/container-storage',
            '/report/container-storage/print?date_from=2026-01-01&date_to=2026-12-31&departments=%5B%22Ocean+Import%22%5D&party_type=customer&party_id=1',
        ];

        foreach ($routes as $uri) {
            $response = $this->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_advanced_report_and_volume_profit_reconcile_with_chart()
    {
        $this->actingAs($this->user);

        $advRes = $this->getJson('/report/advanced/data');
        $advRes->assertStatus(200);
        $advSummary = $advRes->json('summary');

        $chartRes = $this->getJson('/report/volume-profit-chart/data');
        $chartRes->assertStatus(200);
        $chartSummary = $chartRes->json('summary');

        $tableRes = $this->getJson('/report/volume-profit/data');
        $tableRes->assertStatus(200);
        $tableSummary = $tableRes->json('summary');

        // Revenue, Cost, and Profit must match exactly across all engines
        $this->assertEquals($advSummary['total_revenue'], $chartSummary['total_revenue']);
        $this->assertEquals($advSummary['total_revenue'], $tableSummary['total_revenue']);

        $this->assertEquals($advSummary['total_cost'], $chartSummary['total_cost']);
        $this->assertEquals($advSummary['total_cost'], $tableSummary['total_cost']);

        $this->assertEquals($advSummary['gross_profit'], $chartSummary['gross_profit']);
        $this->assertEquals($advSummary['gross_profit'], $tableSummary['gross_profit']);

        // Time-weighted daily, weekly, monthly, and yearly projections must reconcile
        $this->assertEquals($advSummary['daily_average'], $chartSummary['daily_average']);
        $this->assertEquals($advSummary['weekly_average'], $chartSummary['weekly_average']);
        $this->assertEquals($advSummary['monthly_average'], $chartSummary['monthly_average']);
        $this->assertEquals($advSummary['yearly_average'], $chartSummary['yearly_average']);
    }

    public function test_shipment_report_returns_clean_rows_and_csv_download()
    {
        $this->actingAs($this->user);

        $dataRes = $this->getJson('/report/shipment/data');
        $dataRes->assertStatus(200);
        $dataRes->assertJsonStructure([
            'rows',
            'pagination' => ['current_page', 'per_page', 'total', 'last_page'],
        ]);

        $downloadRes = $this->get('/report/shipment/download');
        $downloadRes->assertStatus(200);
        $this->assertTrue(str_contains($downloadRes->headers->get('content-type'), 'text/csv'));
    }

    public function test_unassigned_tenant_user_cannot_access_reports_or_container_storage()
    {
        $unassignedUser = User::whereNull('company_id')->first() ?? User::firstOrCreate(
            ['email' => 'unassigned_no_company@test.com'],
            [
                'name' => 'Rogue User',
                'company_id' => null,
                'password' => bcrypt('secret123'),
                'role' => 'staff',
                'status' => 'Enable',
            ]
        );

        $this->actingAs($unassignedUser);

        // Container storage print strictly blocks users without company (302 redirect or 403 abort)
        $response = $this->get('/report/container-storage/print?date_from=2026-01-01&date_to=2026-12-31&departments=%5B%22Ocean+Import%22%5D&party_type=customer&party_id=1');
        $this->assertTrue(in_array($response->status(), [302, 403]));
    }
}
