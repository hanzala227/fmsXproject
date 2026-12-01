<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Services\DemurrageCalculationService;
use App\Services\NotificationCenterService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DemurrageCalculationServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $dbName = 'freightX_audit';
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $dbName,
        ]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_safe_container_has_safe_status_and_zero_demurrage(): void
    {
        $company = Company::create(['name' => 'DD Safe Test Co']);
        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OIM-DD-SAFE-1',
            'status'     => 'Arrived',
        ]);

        $container = OceanImportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'container_no'    => 'SAFE1234567',
            'lfd'             => Carbon::today()->addDays(5)->format('Y-m-d'),
            'fdd'             => Carbon::today()->addDays(9)->format('Y-m-d'),
            'is_complete'     => false,
        ]);

        $service = app(DemurrageCalculationService::class);
        $analysis = $service->calculateContainerStatus($container);

        $this->assertEquals('SAFE', $analysis['status']);
        $this->assertEquals(5, $analysis['days_to_lfd']);
        $this->assertEquals(0, $analysis['demurrage_days']);
        $this->assertEquals(0.00, $analysis['demurrage_amount']);
        $this->assertFalse($analysis['is_alert_required']);
    }

    public function test_warning_container_flags_alert_when_within_48_hours(): void
    {
        $company = Company::create(['name' => 'DD Warning Test Co']);
        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OIM-DD-WARN-1',
            'status'     => 'Arrived',
        ]);

        $container = OceanImportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'container_no'    => 'WARN7654321',
            'lfd'             => Carbon::today()->addDays(1)->format('Y-m-d'),
            'is_complete'     => false,
        ]);

        $service = app(DemurrageCalculationService::class);
        $analysis = $service->calculateContainerStatus($container);

        $this->assertEquals('WARNING', $analysis['status']);
        $this->assertEquals(1, $analysis['days_to_lfd']);
        $this->assertTrue($analysis['is_alert_required']);
        $this->assertStringContainsString('Expiring', $analysis['status_badge']['text']);
    }

    public function test_critical_container_calculates_overdue_demurrage_liability(): void
    {
        $company = Company::create(['name' => 'DD Critical Test Co']);
        $shipment = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OIM-DD-CRIT-1',
            'status'     => 'Arrived',
        ]);

        // Container sitting at terminal 4 days past LFD
        $container = OceanImportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_import_id' => $shipment->id,
            'container_no'    => 'CRIT9988776',
            'lfd'             => Carbon::today()->subDays(4)->format('Y-m-d'),
            'pickup_date'     => null,
            'is_complete'     => false,
        ]);

        $service = app(DemurrageCalculationService::class);
        $analysis = $service->calculateContainerStatus($container);

        $this->assertEquals('CRITICAL', $analysis['status']);
        $this->assertEquals(4, $analysis['demurrage_days']);
        // 4 days * $175.00 = $700.00
        $this->assertEquals(700.00, $analysis['demurrage_amount']);
        $this->assertTrue($analysis['is_alert_required']);
        $this->assertStringContainsString('Demurrage (4d overdue)', $analysis['status_badge']['text']);
    }

    public function test_completed_container_does_not_flag_alert(): void
    {
        $company = Company::create(['name' => 'DD Complete Test Co']);
        $shipment = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OEX-DD-DONE-1',
            'status'     => 'Completed',
        ]);

        $container = OceanExportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no'    => 'DONE1122334',
            'lfd'             => Carbon::today()->subDays(10)->format('Y-m-d'),
            'pickup_date'     => Carbon::today()->subDays(12)->format('Y-m-d'),
            'empty_ret_date'  => Carbon::today()->subDays(8)->format('Y-m-d'),
            'is_complete'     => true,
        ]);

        $service = app(DemurrageCalculationService::class);
        $analysis = $service->calculateContainerStatus($container);

        $this->assertEquals('COMPLETED', $analysis['status']);
        $this->assertFalse($analysis['is_alert_required']);
    }

    public function test_notification_center_integrates_active_demurrage_alerts_with_tenant_isolation(): void
    {
        $companyA = Company::create(['name' => 'Tenant A Logistics']);
        $companyB = Company::create(['name' => 'Tenant B Logistics']);

        $userA = User::factory()->create([
            'company_id' => $companyA->id,
            'role'       => 'operator',
        ]);

        $userB = User::factory()->create([
            'company_id' => $companyB->id,
            'role'       => 'operator',
        ]);

        $shipmentA = OceanImport::withoutGlobalScopes()->create([
            'company_id' => $companyA->id,
            'file_no'    => 'OIM-TENANT-A-DD',
            'status'     => 'Arrived',
        ]);

        // Container in Company A with LFD tomorrow
        $containerA = OceanImportContainer::withoutGlobalScopes()->create([
            'company_id'      => $companyA->id,
            'ocean_import_id' => $shipmentA->id,
            'container_no'    => 'MSKU5555555',
            'lfd'             => Carbon::today()->addDay()->format('Y-m-d'),
            'is_complete'     => false,
        ]);

        $notificationService = app(NotificationCenterService::class);

        // Fetch notifications for User A
        $resultA = $notificationService->getNotificationsForUser($userA);
        $notificationsA = collect($resultA['notifications']);
        $ddAlertA = $notificationsA->firstWhere('type', 'D&D Alert');

        $this->assertNotNull($ddAlertA, 'User A should receive a D&D Alert for MSKU5555555');
        $this->assertStringContainsString('MSKU5555555', $ddAlertA['title']);
        $this->assertStringContainsString('OIM-TENANT-A-DD', $ddAlertA['title']);
        $this->assertStringContainsString('LFD:', $ddAlertA['message']);

        // Fetch notifications for User B (Company B) - should NOT see Company A's container
        $resultB = $notificationService->getNotificationsForUser($userB);
        $notificationsB = collect($resultB['notifications']);
        $leakedAlert = $notificationsB->firstWhere('ref_no', 'MSKU5555555');

        $this->assertNull($leakedAlert, 'Tenant isolation violation: User B must not see Company A container alert');
    }
}
