<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\DB;

class FinancialJobCostingLockTest extends TestCase
{
    protected $company;
    protected $operatorUser;
    protected $cfoUser;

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

        $this->company = Company::firstOrCreate(
            ['subdomain' => 'lock-test-corp'],
            ['name' => 'Financial Lock Corp', 'status' => 'active', 'is_active' => true]
        );

        $this->operatorUser = User::firstOrCreate(
            ['email' => 'operator_lock@test.com'],
            [
                'name' => 'Operations Clerk',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'User',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->operatorUser->company_id = $this->company->id;
        $this->operatorUser->role = 'User';
        $this->operatorUser->status = 'Enable';
        $this->operatorUser->save();

        $this->cfoUser = User::firstOrCreate(
            ['email' => 'cfo_lock@test.com'],
            [
                'name' => 'Chief Financial Officer',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'CFO',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->cfoUser->company_id = $this->company->id;
        $this->cfoUser->role = 'CFO';
        $this->cfoUser->status = 'Enable';
        $this->cfoUser->save();
    }

    public function test_updating_financially_locked_shipment_is_blocked_with_403()
    {
        $unique = uniqid();
        $shipment = OceanExport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OE-LOCK-' . $unique,
            'mbl_no' => 'MBL-LOCK-' . $unique,
            'status' => 'Completed',
            'is_financially_locked' => true,
            'financially_locked_at' => now(),
            'financially_locked_by' => $this->cfoUser->id,
        ]);

        $payload = [
            'file_no' => 'OE-LOCK-' . $unique,
            'mbl_no' => 'MBL-MODIFIED-' . $unique,
            'vessel_name' => 'Tampered Vessel',
        ];

        // Attempting to update locked shipment returns HTTP 403 Forbidden
        $response = $this->actingAs($this->operatorUser)->putJson(route('ocean-export.update', $shipment->id), $payload);

        $response->assertStatus(403);
        $this->assertStringContainsString('financially locked', $response->json('message'));
    }

    public function test_updating_locked_shipment_container_is_blocked_with_403()
    {
        $unique = uniqid();
        $import = OceanImport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OI-LOCK-' . $unique,
            'mbl_no' => 'OI-MBL-' . $unique,
            'status' => 'Arrived',
            'is_financially_locked' => true,
            'financially_locked_at' => now(),
        ]);

        $container = OceanImportContainer::create([
            'company_id' => $this->company->id,
            'ocean_import_id' => $import->id,
            'container_no' => 'MSKU9988776',
            'remarks' => 'Original audit remarks',
        ]);

        // Attempting to modify container remarks on locked shipment returns 403
        $response = $this->actingAs($this->operatorUser)->postJson(route('ocean-import.containers.remarks', $container->id), [
            'remarks' => 'Tampered remarks on locked shipment',
        ]);

        $response->assertStatus(403);
        $this->assertStringContainsString('financially locked', $response->json('message'));

        // Attempting to delete container on locked shipment returns 403
        $deleteResponse = $this->actingAs($this->operatorUser)->deleteJson(route('ocean-import.containers.destroy', $container->id));
        $deleteResponse->assertStatus(403);
        $this->assertStringContainsString('financially locked', $deleteResponse->json('message'));
    }

    public function test_cfo_override_can_unlock_with_mandatory_audit_reason()
    {
        $unique = uniqid();
        $shipment = OceanExport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OE-AUDIT-' . $unique,
            'mbl_no' => 'MBL-AUDIT-' . $unique,
            'status' => 'Completed',
            'is_financially_locked' => true,
            'financially_locked_at' => now(),
        ]);

        // 1. Attempt unlock without reason -> 422
        $failResponse = $this->actingAs($this->cfoUser)->postJson(route('shipments.financial-lock.toggle'), [
            'shipment_type' => 'OceanExport',
            'shipment_id' => $shipment->id,
            'lock' => false,
            'reason' => '',
        ]);
        $failResponse->assertStatus(422);

        // 2. Unlock with authorized CFO audit reason -> 200
        $auditReason = 'CFO Approved reopening for retroactive carrier bunker fee reconciliation.';
        $successResponse = $this->actingAs($this->cfoUser)->postJson(route('shipments.financial-lock.toggle'), [
            'shipment_type' => 'OceanExport',
            'shipment_id' => $shipment->id,
            'lock' => false,
            'reason' => $auditReason,
        ]);

        $successResponse->assertStatus(200);
        $this->assertTrue($successResponse->json('success'));
        $this->assertFalse((bool) $shipment->fresh()->is_financially_locked);

        // Verify Activity Log was recorded
        $log = ActivityLog::where('company_id', $this->company->id)
            ->where('model_id', $shipment->id)
            ->where('action', 'financial_lock_unlocked')
            ->first();

        $this->assertNotNull($log, 'Audit log entry must be created when financial lock is modified!');
        $this->assertStringContainsString($auditReason, $log->description);
    }
}
