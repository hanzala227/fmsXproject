<?php

namespace Tests\Feature;

use App\Models\AirImport;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\TradePartner;
use App\Models\TruckShipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserAndDocumentHardeningMultiTenantTest extends TestCase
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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'c1emp'], ['name' => 'First Emp Corp', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'c2emp'], ['name' => 'Second Emp Corp', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'admin_c1_emp@example.com'],
            ['name' => 'Tenant 1 Emp Admin', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'admin_c2_emp@example.com'],
            ['name' => 'Tenant 2 Emp Admin', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();
    }

    public function test_two_different_companies_can_have_identical_user_id()
    {
        $sharedUserId = 'EMP-' . strtoupper(substr(uniqid(), -5));

        // Company 1 creates employee with sharedUserId
        $this->actingAs($this->u1);
        $res1 = $this->postJson(route('api.users.store'), [
            'user_id' => $sharedUserId,
            'first_name' => 'John',
            'last_name' => 'C1',
            'email' => 'john_c1_' . uniqid() . '@example.com',
            'role' => 'Operation',
            'status' => 'Enable',
        ]);
        $res1->assertOk();

        $emp1 = User::withoutGlobalScopes()->where('company_id', $this->c1->id)->where('user_id', $sharedUserId)->first();
        $this->assertNotNull($emp1);
        $this->assertEquals($this->c1->id, $emp1->company_id);

        // Company 2 creates employee with the EXACT SAME user_id
        $this->actingAs($this->u2);
        $res2 = $this->postJson(route('api.users.store'), [
            'user_id' => $sharedUserId,
            'first_name' => 'David',
            'last_name' => 'C2',
            'email' => 'david_c2_' . uniqid() . '@example.com',
            'role' => 'Operation',
            'status' => 'Enable',
        ]);
        $res2->assertOk();

        $emp2 = User::withoutGlobalScopes()->where('company_id', $this->c2->id)->where('user_id', $sharedUserId)->first();
        $this->assertNotNull($emp2);
        $this->assertEquals($this->c2->id, $emp2->company_id);
    }

    public function test_same_company_cannot_duplicate_user_id()
    {
        $userId = 'EMP-' . strtoupper(substr(uniqid(), -5));

        $this->actingAs($this->u1);
        $res1 = $this->postJson(route('api.users.store'), [
            'user_id' => $userId,
            'first_name' => 'Alice',
            'last_name' => 'First',
            'email' => 'alice_' . uniqid() . '@example.com',
            'role' => 'Operation',
            'status' => 'Enable',
        ]);
        $res1->assertOk();

        // Same company attempting duplicate user_id must fail validation
        $res2 = $this->postJson(route('api.users.store'), [
            'user_id' => $userId,
            'first_name' => 'Bob',
            'last_name' => 'Second',
            'email' => 'bob_' . uniqid() . '@example.com',
            'role' => 'Operation',
            'status' => 'Enable',
        ]);
        $res2->assertStatus(422);
        $res2->assertJsonValidationErrors(['user_id']);
    }

    public function test_cross_tenant_air_import_document_deletion_is_blocked()
    {
        $ai = AirImport::create([
            'company_id' => $this->c1->id,
            'file_no' => 'AI-DOC-' . uniqid(),
            'hawb_no' => 'HAWB-' . uniqid(),
        ]);

        $doc = Document::create([
            'documentable_type' => AirImport::class,
            'documentable_id' => $ai->id,
            'file_name' => 'air_confidential.pdf',
            'file_path' => 'documents/air_confidential.pdf',
            'file_type' => 'pdf',
        ]);

        $this->actingAs($this->u2);
        $response = $this->deleteJson(url('/air-import/documents/' . $doc->id));
        $response->assertStatus(403);

        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
    }

    public function test_cross_tenant_truck_shipment_document_deletion_is_blocked()
    {
        $truck = TruckShipment::create([
            'company_id' => $this->c1->id,
            'file_no' => 'TS-DOC-' . uniqid(),
        ]);

        $doc = Document::create([
            'documentable_type' => TruckShipment::class,
            'documentable_id' => $truck->id,
            'file_name' => 'truck_confidential.pdf',
            'file_path' => 'documents/truck_confidential.pdf',
            'file_type' => 'pdf',
        ]);

        $this->actingAs($this->u2);
        $response = $this->deleteJson(url('/api/truck-shipments/documents/' . $doc->id));
        $response->assertStatus(403);

        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
    }

    public function test_cross_tenant_invoice_document_deletion_is_blocked()
    {
        $tp = TradePartner::create([
            'company_id' => $this->c1->id,
            'name' => 'Invoice Customer ' . uniqid(),
            'code' => 'TP-' . uniqid(),
            'type' => 'CUSTOMER',
        ]);

        $invoice = Invoice::create([
            'company_id' => $this->c1->id,
            'invoice_no' => 'INV-DOC-' . uniqid(),
            'bill_to_id' => $tp->id,
            'invoice_date' => now(),
            'due_date' => now()->addDays(30),
            'currency_id' => 1,
            'type' => 'AR',
            'status' => 'DRAFT',
        ]);

        $doc = Document::create([
            'documentable_type' => Invoice::class,
            'documentable_id' => $invoice->id,
            'file_name' => 'invoice_bill.pdf',
            'file_path' => 'documents/invoice_bill.pdf',
            'file_type' => 'pdf',
        ]);

        $this->actingAs($this->u2);
        $response = $this->deleteJson(url('/accounting/invoice/documents/' . $doc->id));
        $response->assertStatus(403);

        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
    }
}
