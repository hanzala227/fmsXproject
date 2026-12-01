<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Document;
use App\Models\TradePartner;
use App\Models\User;
use App\Models\WarehouseAutomobile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WarehouseAutomobileMultiTenantIsolationTest extends TestCase
{
    private Company $c1;
    private Company $c2;
    private User $u1;
    private User $u2;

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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'c1auto'], ['name' => 'First Corp Auto', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'c2auto'], ['name' => 'Second Corp Auto', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'tenant1_auto@example.com'],
            ['name' => 'Tenant 1 Auto User', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'tenant2_auto@example.com'],
            ['name' => 'Tenant 2 Auto User', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();

        WarehouseAutomobile::withoutGlobalScopes()->whereIn('company_id', [$this->c1->id, $this->c2->id])->forceDelete();
    }

    private function generateValidVin(): string
    {
        $prefix8 = '1FAFP53U';
        $modelYear = '1';
        $plant = 'A';
        $serial = sprintf('%06d', mt_rand(100000, 999999));
        $weights = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];
        $trans = [
            'A'=>1,'B'=>2,'C'=>3,'D'=>4,'E'=>5,'F'=>6,'G'=>7,'H'=>8,
            'J'=>1,'K'=>2,'L'=>3,'M'=>4,'N'=>5,'P'=>7,'R'=>9,
            'S'=>2,'T'=>3,'U'=>4,'V'=>5,'W'=>6,'X'=>7,'Y'=>8,'Z'=>9,
            '0'=>0,'1'=>1,'2'=>2,'3'=>3,'4'=>4,'5'=>5,'6'=>6,'7'=>7,'8'=>8,'9'=>9
        ];
        $chars17WithoutCheck = $prefix8 . '0' . $modelYear . $plant . $serial;
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $c = $chars17WithoutCheck[$i];
            $val = $trans[$c] ?? 0;
            $sum += ($val * $weights[$i]);
        }
        $rem = $sum % 11;
        $checkDigit = ($rem === 10) ? 'X' : (string) $rem;
        return $prefix8 . $checkDigit . $modelYear . $plant . $serial;
    }

    public function test_two_different_companies_can_use_the_same_vin_no()
    {
        $testVin = $this->generateValidVin();

        // Tenant 1 creates automobile with VIN
        $this->actingAs($this->u1);
        $response1 = $this->post(route('warehouse.automobile.store'), [
            'vin_no' => $testVin,
            'maker' => 'Toyota',
            'model' => 'Camry',
            'year' => '2024',
        ]);
        $response1->assertSessionHasNoErrors();

        $auto1 = WarehouseAutomobile::where('company_id', $this->c1->id)->where('vin_no', $testVin)->first();
        $this->assertNotNull($auto1);
        $this->assertEquals($this->c1->id, $auto1->company_id);

        // Tenant 2 creates automobile with EXACT SAME VIN
        $this->actingAs($this->u2);
        $response2 = $this->post(route('warehouse.automobile.store'), [
            'vin_no' => $testVin,
            'maker' => 'Honda',
            'model' => 'Civic',
            'year' => '2023',
        ]);
        $response2->assertSessionHasNoErrors();

        $auto2 = WarehouseAutomobile::where('company_id', $this->c2->id)->where('vin_no', $testVin)->first();
        $this->assertNotNull($auto2);
        $this->assertEquals($this->c2->id, $auto2->company_id);
    }

    public function test_same_company_cannot_duplicate_vin_no()
    {
        $testVin = $this->generateValidVin();

        $this->actingAs($this->u1);
        $this->post(route('warehouse.automobile.store'), [
            'vin_no' => $testVin,
            'maker' => 'Toyota',
        ])->assertSessionHasNoErrors();

        // Attempt duplicate within same company
        $response = $this->post(route('warehouse.automobile.store'), [
            'vin_no' => $testVin,
            'maker' => 'Ford',
        ]);
        $response->assertSessionHasErrors(['vin_no']);
    }

    public function test_tenant_cannot_assign_cross_tenant_trade_partner_as_customer()
    {
        // Partner belonging to Company 2
        $tp2 = TradePartner::create([
            'company_id' => $this->c2->id,
            'name' => 'Foreign Client C2',
            'code' => 'TP2-' . uniqid(),
            'role_customer' => 1,
        ]);

        $this->actingAs($this->u1);
        $response = $this->post(route('warehouse.automobile.store'), [
            'vin_no' => 'VIN-CROSS-' . uniqid(),
            'customer_id' => $tp2->id, // Belongs to C2!
        ]);

        $response->assertSessionHasErrors(['customer_id']);
    }

    public function test_create_and_edit_dropdowns_do_not_leak_other_company_partners()
    {
        $tp1 = TradePartner::create([
            'company_id' => $this->c1->id,
            'name' => 'Secret Customer C1',
            'code' => 'TP1-' . uniqid(),
        ]);
        $tp2 = TradePartner::create([
            'company_id' => $this->c2->id,
            'name' => 'Secret Customer C2',
            'code' => 'TP2-' . uniqid(),
        ]);

        $this->actingAs($this->u1);
        $response = $this->get(route('warehouse.automobile.create'));
        $response->assertOk();
        $customers = $response->viewData('customers');

        $this->assertTrue($customers->contains('id', $tp1->id));
        $this->assertFalse($customers->contains('id', $tp2->id));
    }

    public function test_cross_tenant_document_deletion_and_purpose_update_is_forbidden()
    {
        Storage::fake('public');

        // Automobile in Company 1
        $auto1 = WarehouseAutomobile::create([
            'company_id' => $this->c1->id,
            'vin_no' => 'VIN-DOC-' . uniqid(),
            'created_by' => $this->u1->id,
        ]);

        $doc1 = Document::create([
            'documentable_type' => WarehouseAutomobile::class,
            'documentable_id' => $auto1->id,
            'file_name' => 'secret_c1_title.pdf',
            'file_path' => 'warehouse/automobile/documents/secret_c1_title.pdf',
            'document_type' => 'Title',
            'uploaded_by' => $this->u1->id,
        ]);

        // Company 2 attempts to delete C1's document
        $this->actingAs($this->u2);
        $delResponse = $this->deleteJson(route('warehouse.automobile.documents.destroy', $doc1->id));
        $delResponse->assertStatus(403);
        $this->assertDatabaseHas('documents', ['id' => $doc1->id]);

        // Company 2 attempts to update C1's document purpose
        $updateResponse = $this->patchJson(route('warehouse.automobile.documents.purpose', $doc1->id), [
            'document_type' => 'Tampered',
        ]);
        $updateResponse->assertStatus(403);
    }
}
