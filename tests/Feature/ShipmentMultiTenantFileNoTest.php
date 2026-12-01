<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\User;
use Tests\TestCase;

class ShipmentMultiTenantFileNoTest extends TestCase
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

    public function test_different_tenants_can_create_ocean_export_with_identical_file_no()
    {
        $compA = Company::firstOrCreate(['name' => 'Tenant Alpha Shipping'], ['status' => 'active']);
        $compB = Company::firstOrCreate(['name' => 'Tenant Beta Shipping'], ['status' => 'active']);

        $userA = User::firstOrCreate(['email' => 'admin_alpha@example.com'], [
            'name' => 'Admin Alpha',
            'password' => bcrypt('password123'),
            'company_id' => $compA->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $userA->status = 'Enable';
        $userA->save();

        $userB = User::firstOrCreate(['email' => 'admin_beta@example.com'], [
            'name' => 'Admin Beta',
            'password' => bcrypt('password123'),
            'company_id' => $compB->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $userB->status = 'Enable';
        $userB->save();

        $sharedFileNo = 'EXP-TEST-' . uniqid();

        // Tenant A creates Ocean Export
        $shipmentA = OceanExport::withoutTenant()->create([
            'company_id' => $compA->id,
            'file_no'    => $sharedFileNo,
            'status'     => 'Active',
            'created_by' => $userA->id,
        ]);

        // Tenant B creates Ocean Export with identical file_no (Must succeed without SQL 1062)
        $shipmentB = OceanExport::withoutTenant()->create([
            'company_id' => $compB->id,
            'file_no'    => $sharedFileNo,
            'status'     => 'Active',
            'created_by' => $userB->id,
        ]);

        try {
            $this->assertEquals($sharedFileNo, $shipmentA->file_no);
            $this->assertEquals($sharedFileNo, $shipmentB->file_no);
            $this->assertNotEquals($shipmentA->company_id, $shipmentB->company_id);

            $this->assertDatabaseHas('ocean_exports', [
                'id' => $shipmentA->id,
                'company_id' => $compA->id,
                'file_no' => $sharedFileNo,
            ]);
            $this->assertDatabaseHas('ocean_exports', [
                'id' => $shipmentB->id,
                'company_id' => $compB->id,
                'file_no' => $sharedFileNo,
            ]);
        } finally {
            $shipmentA->forceDelete();
            $shipmentB->forceDelete();
        }
    }

    public function test_same_tenant_duplicate_file_no_is_rejected_by_validation()
    {
        $comp = Company::firstOrCreate(['name' => 'Tenant Alpha Shipping'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'admin_alpha@example.com'], [
            'name' => 'Admin Alpha',
            'password' => bcrypt('password123'),
            'company_id' => $comp->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $fileNo = 'EXP-DUP-' . uniqid();

        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $comp->id,
            'file_no'    => $fileNo,
            'status'     => 'Active',
            'created_by' => $user->id,
        ]);

        try {
            $response = $this->actingAs($user)->post(route('ocean-export.store'), [
                'file_no' => $fileNo,
                'ship_type' => 'FCL',
            ]);

            $response->assertSessionHasErrors(['file_no']);
        } finally {
            $shipment->forceDelete();
        }
    }

    public function test_different_tenants_can_create_ocean_import_with_identical_file_no()
    {
        $compA = Company::firstOrCreate(['name' => 'Tenant Alpha Shipping'], ['status' => 'active']);
        $compB = Company::firstOrCreate(['name' => 'Tenant Beta Shipping'], ['status' => 'active']);

        $userA = User::firstOrCreate(['email' => 'admin_alpha@example.com'], [
            'name' => 'Admin Alpha',
            'password' => bcrypt('password123'),
            'company_id' => $compA->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $userA->status = 'Enable';
        $userA->save();

        $sharedFileNo = 'IMP-TEST-' . uniqid();

        $importA = OceanImport::withoutTenant()->create([
            'company_id' => $compA->id,
            'file_no'    => $sharedFileNo,
            'status'     => 'Active',
            'created_by' => $userA->id,
        ]);

        $importB = OceanImport::withoutTenant()->create([
            'company_id' => $compB->id,
            'file_no'    => $sharedFileNo,
            'status'     => 'Active',
            'created_by' => $userA->id,
        ]);

        try {
            $this->assertEquals($sharedFileNo, $importA->file_no);
            $this->assertEquals($sharedFileNo, $importB->file_no);
            $this->assertNotEquals($importA->company_id, $importB->company_id);

            $this->assertDatabaseHas('ocean_imports', [
                'id' => $importA->id,
                'company_id' => $compA->id,
                'file_no' => $sharedFileNo,
            ]);
            $this->assertDatabaseHas('ocean_imports', [
                'id' => $importB->id,
                'company_id' => $compB->id,
                'file_no' => $sharedFileNo,
            ]);
        } finally {
            $importA->forceDelete();
            $importB->forceDelete();
        }
    }
}
