<?php

namespace Tests\Feature;

use App\Models\AirExport;
use App\Models\AirExportHbl;
use App\Models\AirImport;
use App\Models\AirImportHbl;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanExportHbl;
use App\Models\OceanImport;
use App\Models\OceanImportHbl;
use App\Models\TruckShipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MblListTenantIsolationTest extends TestCase
{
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
    }

    public function test_mbl_list_is_strictly_tenant_isolated_across_all_four_modes(): void
    {
        $company1 = Company::firstOrCreate(
            ['subdomain' => 'c1mbltest'],
            ['name' => 'Company One MBL Test', 'status' => 'active']
        );
        $company2 = Company::firstOrCreate(
            ['subdomain' => 'c2mbltest'],
            ['name' => 'Company Two MBL Test', 'status' => 'active']
        );

        $user1 = User::firstOrCreate(
            ['email' => 'admin_c1_mbl@fms.com'],
            [
                'name' => 'Admin C1 MBL',
                'company_id' => $company1->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $user2 = User::firstOrCreate(
            ['email' => 'admin_c2_mbl@fms.com'],
            [
                'name' => 'Admin C2 MBL',
                'company_id' => $company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );

        // Create or update shipments in Company 1
        $oe1 = OceanExport::updateOrCreate(
            ['file_no' => 'OE-C1-001'],
            [
                'company_id' => $company1->id,
                'mbl_no'     => 'MAEU11111111',
            ]
        );
        $oi1 = OceanImport::updateOrCreate(
            ['file_no' => 'OI-C1-001'],
            [
                'company_id' => $company1->id,
                'mbl_no'     => 'MSCU22222222',
            ]
        );
        $ae1 = AirExport::updateOrCreate(
            ['file_no' => 'AE-C1-001'],
            [
                'company_id' => $company1->id,
                'mawb_no'    => '176-12345675',
            ]
        );
        $ai1 = AirImport::updateOrCreate(
            ['file_no' => 'AI-C1-001'],
            [
                'company_id' => $company1->id,
                'mawb_no'    => '020-98765431',
            ]
        );

        // 1. Authenticate as Company 2 user - MUST NOT see Company 1's records
        $response = $this->actingAs($user2)->get(route('ocean-export.mbl-list'));
        $response->assertStatus(200);
        $response->assertDontSee('OE-C1-001');
        $response->assertDontSee('MAEU11111111');

        $response = $this->actingAs($user2)->get(route('ocean-import.mbl-list'));
        $response->assertStatus(200);
        $response->assertDontSee('OI-C1-001');
        $response->assertDontSee('MSCU22222222');

        $response = $this->actingAs($user2)->get(route('air-export.mbl-list'));
        $response->assertStatus(200);
        $response->assertDontSee('AE-C1-001');
        $response->assertDontSee('176-12345675');

        $response = $this->actingAs($user2)->get(route('air-import.mbl-list'));
        $response->assertStatus(200);
        $response->assertDontSee('AI-C1-001');
        $response->assertDontSee('020-98765431');

        // 2. Authenticate as Company 1 user - MUST see Company 1's records
        $response = $this->actingAs($user1)->get(route('ocean-export.mbl-list'));
        $response->assertStatus(200);
        $response->assertSee('OE-C1-001');

        $response = $this->actingAs($user1)->get(route('ocean-import.mbl-list'));
        $response->assertStatus(200);
        $response->assertSee('OI-C1-001');

        $response = $this->actingAs($user1)->get(route('air-export.mbl-list'));
        $response->assertStatus(200);
        $response->assertSee('AE-C1-001');

        $response = $this->actingAs($user1)->get(route('air-import.mbl-list'));
        $response->assertStatus(200);
        $response->assertSee('AI-C1-001');
    }

    public function test_hbl_list_is_strictly_tenant_isolated_across_all_four_modes(): void
    {
        $company1 = Company::firstOrCreate(
            ['subdomain' => 'c1mbltest'],
            ['name' => 'Company One MBL Test', 'status' => 'active']
        );
        $company2 = Company::firstOrCreate(
            ['subdomain' => 'c2mbltest'],
            ['name' => 'Company Two MBL Test', 'status' => 'active']
        );

        $user1 = User::firstOrCreate(
            ['email' => 'admin_c1_mbl@fms.com'],
            ['company_id' => $company1->id]
        );
        $user2 = User::firstOrCreate(
            ['email' => 'admin_c2_mbl@fms.com'],
            ['company_id' => $company2->id]
        );

        $oe1 = OceanExport::updateOrCreate(
            ['file_no' => 'OE-C1-001'],
            ['company_id' => $company1->id, 'mbl_no' => 'MAEU11111111']
        );
        $oi1 = OceanImport::updateOrCreate(
            ['file_no' => 'OI-C1-001'],
            ['company_id' => $company1->id, 'mbl_no' => 'MSCU22222222']
        );
        $ae1 = AirExport::updateOrCreate(
            ['file_no' => 'AE-C1-001'],
            ['company_id' => $company1->id, 'mawb_no' => '176-12345675']
        );
        $ai1 = AirImport::updateOrCreate(
            ['file_no' => 'AI-C1-001'],
            ['company_id' => $company1->id, 'mawb_no' => '020-98765431']
        );

        $oeHbl = OceanExportHbl::updateOrCreate(
            ['hbl_no' => 'OE-HBL-C1-999'],
            ['company_id' => $company1->id, 'ocean_export_id' => $oe1->id]
        );
        $oiHbl = OceanImportHbl::updateOrCreate(
            ['hbl_no' => 'OI-HBL-C1-999'],
            ['company_id' => $company1->id, 'ocean_import_id' => $oi1->id]
        );
        $aeHbl = AirExportHbl::updateOrCreate(
            ['hawb_no' => 'AE-HAWB-C1-999'],
            ['company_id' => $company1->id, 'air_export_id' => $ae1->id]
        );
        $aiHbl = AirImportHbl::updateOrCreate(
            ['hawb_no' => 'AI-HAWB-C1-999'],
            ['company_id' => $company1->id, 'air_import_id' => $ai1->id]
        );

        // 1. Company 2 must not see Company 1's HBLs
        $this->actingAs($user2)->get(route('ocean-export.hbl-list'))
            ->assertStatus(200)
            ->assertDontSee('OE-HBL-C1-999');

        $this->actingAs($user2)->get(route('ocean-import.hbl-list'))
            ->assertStatus(200)
            ->assertDontSee('OI-HBL-C1-999');

        $this->actingAs($user2)->get(route('air-export.hbl-list'))
            ->assertStatus(200)
            ->assertDontSee('AE-HAWB-C1-999');

        $this->actingAs($user2)->get(route('air-import.hbl-list'))
            ->assertStatus(200)
            ->assertDontSee('AI-HAWB-C1-999');

        // 2. Company 1 sees their HBLs
        $this->actingAs($user1)->get(route('ocean-export.hbl-list'))
            ->assertStatus(200)
            ->assertSee('OE-HBL-C1-999');

        $this->actingAs($user1)->get(route('ocean-import.hbl-list'))
            ->assertStatus(200)
            ->assertSee('OI-HBL-C1-999');

        $this->actingAs($user1)->get(route('air-export.hbl-list'))
            ->assertStatus(200)
            ->assertSee('AE-HAWB-C1-999');

        $this->actingAs($user1)->get(route('air-import.hbl-list'))
            ->assertStatus(200)
            ->assertSee('AI-HAWB-C1-999');
    }

    public function test_profit_views_are_strictly_tenant_isolated_across_all_modes(): void
    {
        $company1 = Company::firstOrCreate(
            ['subdomain' => 'c1mbltest'],
            ['name' => 'Company One MBL Test', 'status' => 'active']
        );
        $company2 = Company::firstOrCreate(
            ['subdomain' => 'c2mbltest'],
            ['name' => 'Company Two MBL Test', 'status' => 'active']
        );

        $user1 = User::firstOrCreate(
            ['email' => 'admin_c1_mbl@fms.com'],
            ['company_id' => $company1->id]
        );
        $user2 = User::firstOrCreate(
            ['email' => 'admin_c2_mbl@fms.com'],
            ['company_id' => $company2->id]
        );

        $oe1 = OceanExport::updateOrCreate(
            ['file_no' => 'OE-C1-001'],
            ['company_id' => $company1->id, 'mbl_no' => 'MAEU11111111']
        );
        $oi1 = OceanImport::updateOrCreate(
            ['file_no' => 'OI-C1-001'],
            ['company_id' => $company1->id, 'mbl_no' => 'MSCU22222222']
        );
        $ae1 = AirExport::updateOrCreate(
            ['file_no' => 'AE-C1-001'],
            ['company_id' => $company1->id, 'mawb_no' => '176-12345675']
        );
        $ai1 = AirImport::updateOrCreate(
            ['file_no' => 'AI-C1-001'],
            ['company_id' => $company1->id, 'mawb_no' => '020-98765431']
        );
        $ts1 = TruckShipment::updateOrCreate(
            ['file_no' => 'TS-C1-001'],
            ['company_id' => $company1->id, 'mbl_no' => 'TRK-MBL-111']
        );

        // 1. Company 2 attempting to view Company 1's profit details MUST be rejected (404/403)
        $this->actingAs($user2)->get(route('ocean-export.profit-detail', $oe1->id))->assertStatus(404);
        $this->actingAs($user2)->get(route('ocean-export.profit-summary', $oe1->id))->assertStatus(404);

        $this->actingAs($user2)->get(route('ocean-import.profit-detail', $oi1->id))->assertStatus(404);
        $this->actingAs($user2)->get(route('ocean-import.profit-summary', $oi1->id))->assertStatus(404);

        $this->actingAs($user2)->get(route('air-export.profit-detail', $ae1->id))->assertStatus(404);
        $this->actingAs($user2)->get(route('air-export.profit-summary', $ae1->id))->assertStatus(404);

        $this->actingAs($user2)->get(route('air-import.profit-detail', $ai1->id))->assertStatus(404);
        $this->actingAs($user2)->get(route('air-import.profit-summary', $ai1->id))->assertStatus(404);

        $this->actingAs($user2)->get(route('truck.profit-report-detail', $ts1->id))->assertStatus(404);
        $this->actingAs($user2)->get(route('truck.profit-report-summary', $ts1->id))->assertStatus(404);

        // 2. Company 1 user CAN view their own profit views
        $this->actingAs($user1)->get(route('ocean-export.profit-detail', $oe1->id))->assertStatus(200);
        $this->actingAs($user1)->get(route('ocean-import.profit-detail', $oi1->id))->assertStatus(200);
        $this->actingAs($user1)->get(route('air-export.profit-detail', $ae1->id))->assertStatus(200);
        $this->actingAs($user1)->get(route('air-import.profit-detail', $ai1->id))->assertStatus(200);
        $this->actingAs($user1)->get(route('truck.profit-report-detail', $ts1->id))->assertStatus(200);
    }
}
