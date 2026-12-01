<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\OceanExport;
use App\Models\User;
use Tests\TestCase;

class ShipmentActivityLogTest extends TestCase
{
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
    }

    public function test_shipment_creation_and_update_automatically_logs_activity()
    {
        $company = Company::firstOrCreate(['name' => 'Demo Activity Shipping Co'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'operator_activity@example.com'], [
            'name' => 'Operator Activity',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Operator',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $this->actingAs($user);

        // 1. Create Ocean Export
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-ACT-' . uniqid(),
            'status'     => 'Booked',
            'created_by' => $user->id,
        ]);

        try {
            $createdLog = $shipment->statusLogs()->where('status_name', 'Shipment Created')->first();
            $this->assertNotNull($createdLog);
            $this->assertEquals($user->id, $createdLog->user_id);

            // 2. Update Ocean Export
            $shipment->update([
                'booking_no' => 'BKG-ACT-123',
                'internal_remark' => 'Updated by test',
            ]);

            $updatedLog = $shipment->statusLogs()->where('status_name', 'Shipment Modified')->first();
            $this->assertNotNull($updatedLog);
            $this->assertStringContainsString('booking_no', $updatedLog->details);
        } finally {
            $shipment->statusLogs()->delete();
            $shipment->forceDelete();
        }
    }
}
