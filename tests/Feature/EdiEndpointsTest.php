<?php

namespace Tests\Feature;

use App\Models\AirExport;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Models\User;
use Tests\TestCase;

class EdiEndpointsTest extends TestCase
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

    public function test_unauthenticated_user_cannot_access_edi_endpoints()
    {
        $response = $this->get(route('edi.ocean-export.iftmin.preview', 9999));
        $response->assertRedirect(route('login'));

        $hubResponse = $this->get(route('edi.hub'));
        $hubResponse->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_access_edi_hub_dashboard()
    {
        $company = Company::firstOrCreate(['name' => 'EDI Test Company'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'edi_tester@example.com'], [
            'name' => 'EDI Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'user',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $response = $this->actingAs($user)->get(route('edi.hub'));
        $response->assertStatus(200);
        $response->assertSee('EDI TRANSMISSION CENTER');
    }

    public function test_authenticated_user_can_preview_and_download_iftmin()
    {
        $company = Company::firstOrCreate(['name' => 'EDI Test Company'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'edi_tester@example.com'], [
            'name' => 'EDI Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'user',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $unique = uniqid();
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-EDI-' . $unique,
            'booking_no' => 'BK-EDI-' . $unique,
        ]);

        try {
            $previewResponse = $this->actingAs($user)->get(route('edi.ocean-export.iftmin.preview', $shipment->id));
            $previewResponse->assertStatus(200);
            $previewResponse->assertJsonStructure([
                'success',
                'message_type',
                'file_name',
                'control_ref',
                'segment_count',
                'raw_edi',
            ]);

            $downloadResponse = $this->actingAs($user)->get(route('edi.ocean-export.iftmin.download', $shipment->id));
            $downloadResponse->assertStatus(200);
            $this->assertStringContainsString('IFTMIN:D:96A:UN', $downloadResponse->streamedContent());
        } finally {
            $shipment->forceDelete();
        }
    }

    public function test_authenticated_user_can_preview_and_download_vermas()
    {
        $company = Company::firstOrCreate(['name' => 'EDI Test Company'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'edi_tester@example.com'], [
            'name' => 'EDI Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'user',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $unique = uniqid();
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-VGM-' . $unique,
            'booking_no' => 'BK-VGM-' . $unique,
        ]);

        $container = OceanExportContainer::withoutTenant()->create([
            'company_id' => $company->id,
            'ocean_export_id' => $shipment->id,
            'container_no' => 'TEST1234567',
            'weight_kg' => 25000,
        ]);

        try {
            $previewResponse = $this->actingAs($user)->get(route('edi.ocean-export.vermas.preview', [
                'id' => $shipment->id,
                'container_id' => $container->id,
            ]));
            $previewResponse->assertStatus(200);
            $previewResponse->assertJsonStructure([
                'success',
                'message_type',
                'raw_edi',
            ]);

            $downloadResponse = $this->actingAs($user)->get(route('edi.ocean-export.vermas.download', [
                'id' => $shipment->id,
                'container_id' => $container->id,
            ]));
            $downloadResponse->assertStatus(200);
            $this->assertStringContainsString('VERMAS:D:16A:UN', $downloadResponse->streamedContent());
        } finally {
            $container->forceDelete();
            $shipment->forceDelete();
        }
    }

    public function test_authenticated_user_can_download_air_cargo_imp()
    {
        $company = Company::firstOrCreate(['name' => 'EDI Test Company'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'edi_tester@example.com'], [
            'name' => 'EDI Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'user',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $unique = uniqid();
        $air = AirExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'AE-EDI-' . $unique,
            'mawb_no'    => '176-88776655',
            'flight_no'  => 'QR007',
            'pkg_qty'    => 10,
            'gross_weight' => 500.0,
        ]);

        try {
            $fwbResponse = $this->actingAs($user)->get(route('edi.air-export.fwb.download', $air->id));
            $fwbResponse->assertStatus(200);
            $this->assertStringContainsString('FWB/16', $fwbResponse->streamedContent());

            $fhlResponse = $this->actingAs($user)->get(route('edi.air-export.fhl.download', $air->id));
            $fhlResponse->assertStatus(200);
            $this->assertStringContainsString('FHL/4', $fhlResponse->streamedContent());
        } finally {
            $air->forceDelete();
        }
    }
}
