<?php

namespace Tests\Feature;

use App\Models\AccountingPayment;
use App\Models\AirImport;
use App\Models\AirImportContainer;
use App\Models\Company;
use App\Models\Document;
use App\Models\GLCode;
use App\Models\PaymentMemo;
use App\Models\Quotation;
use App\Models\TradePartner;
use App\Models\User;
use App\Models\WarehouseReceipt;
use App\Models\WarehouseReceiving;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinalMultiTenantHardeningSweepTest extends TestCase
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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'c1sweep'], ['name' => 'First Sweep Corp', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'c2sweep'], ['name' => 'Second Sweep Corp', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'u1_sweep@example.com'],
            ['name' => 'Tenant 1 Sweep User', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'u2_sweep@example.com'],
            ['name' => 'Tenant 2 Sweep User', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();
    }

    public function test_two_companies_can_have_identical_gl_codes()
    {
        $code = 'GL-' . strtoupper(substr(uniqid(), -5));

        // Company 1 creates GL Code
        $this->actingAs($this->u1);
        $res1 = $this->postJson(route('api.gl-codes.bulk-save'), [
            'codes' => [
                [
                    'gl_code' => $code,
                    'gl_name_eng' => 'Test Revenue C1',
                    'name_type' => 'Revenue',
                    'is_active' => true,
                ]
            ]
        ]);
        $res1->assertOk();
        $this->assertTrue($res1->json('success'));

        $record1 = GLCode::withoutGlobalScopes()->where('company_id', $this->c1->id)->where('gl_code', $code)->first();
        $this->assertNotNull($record1);
        $this->assertEquals($this->c1->id, $record1->company_id);

        // Company 2 creates GL Code with exact same code
        $this->actingAs($this->u2);
        $res2 = $this->postJson(route('api.gl-codes.bulk-save'), [
            'codes' => [
                [
                    'gl_code' => $code,
                    'gl_name_eng' => 'Test Revenue C2',
                    'name_type' => 'Revenue',
                    'is_active' => true,
                ]
            ]
        ]);
        $res2->assertOk();
        $this->assertTrue($res2->json('success'));

        $record2 = GLCode::withoutGlobalScopes()->where('company_id', $this->c2->id)->where('gl_code', $code)->first();
        $this->assertNotNull($record2);
        $this->assertEquals($this->c2->id, $record2->company_id);
    }

    public function test_same_company_cannot_duplicate_gl_code()
    {
        $code = 'GL-' . strtoupper(substr(uniqid(), -5));

        $this->actingAs($this->u1);
        $res1 = $this->postJson(route('api.gl-codes.bulk-save'), [
            'codes' => [
                [
                    'gl_code' => $code,
                    'gl_name_eng' => 'Test Duplicate 1',
                    'name_type' => 'Expense',
                    'is_active' => true,
                ]
            ]
        ]);
        $res1->assertOk();

        // Second creation attempt by same company with same code must fail with 422
        $res2 = $this->postJson(route('api.gl-codes.bulk-save'), [
            'codes' => [
                [
                    'gl_code' => $code,
                    'gl_name_eng' => 'Test Duplicate 2',
                    'name_type' => 'Expense',
                    'is_active' => true,
                ]
            ]
        ]);
        $res2->assertStatus(422);
        $this->assertFalse($res2->json('success'));
    }

    public function test_cross_company_warehouse_receiving_document_deletion_is_forbidden()
    {
        $receipt = WarehouseReceipt::create([
            'company_id' => $this->c1->id,
            'receipt_no' => 'WR-' . uniqid(),
            'status' => 'DRAFT',
        ]);

        $receiving = WarehouseReceiving::create([
            'company_id' => $this->c1->id,
            'warehouse_receipt_id' => $receipt->id,
            'receiving_no' => 'RCV-' . uniqid(),
            'status' => 'DRAFT',
        ]);

        $doc = Document::create([
            'company_id' => $this->c1->id,
            'documentable_type' => WarehouseReceiving::class,
            'documentable_id' => $receiving->id,
            'file_name' => 'rcv_secret.pdf',
            'file_path' => 'documents/rcv_secret.pdf',
            'file_type' => 'pdf',
        ]);

        // User 2 (Company 2) tries to delete Company 1's receiving document
        $this->actingAs($this->u2);
        $response = $this->deleteJson(route('receiving.documents.destroy', $doc->id));
        $this->assertTrue(in_array($response->status(), [403, 404]));

        // Verify document still exists in DB
        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
    }

    public function test_cross_company_quotation_document_deletion_is_forbidden()
    {
        $quotation = Quotation::create([
            'company_id' => $this->c1->id,
            'quote_no' => 'QT-' . uniqid(),
            'status' => 'draft',
        ]);

        $doc = Document::create([
            'company_id' => $this->c1->id,
            'documentable_type' => Quotation::class,
            'documentable_id' => $quotation->id,
            'file_name' => 'quote_confidential.pdf',
            'file_path' => 'documents/quote_confidential.pdf',
            'file_type' => 'pdf',
        ]);

        $this->actingAs($this->u2);
        $response = $this->deleteJson(url('/sales/quotations/documents/' . $doc->id));
        $this->assertTrue(in_array($response->status(), [403, 404]));

        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
    }

    public function test_cross_company_air_import_container_update_is_forbidden()
    {
        $airImport = AirImport::create([
            'company_id' => $this->c1->id,
            'file_no' => 'AI-' . uniqid(),
            'hawb_no' => 'HAWB-' . uniqid(),
        ]);

        $container = AirImportContainer::create([
            'company_id' => $this->c1->id,
            'air_import_id' => $airImport->id,
            'container_no' => 'CONT-ORIGINAL',
        ]);

        // User 2 attempts to modify container belonging to Company 1
        $this->actingAs($this->u2);
        $response = $this->putJson(route('air-import.containers.update', $container->id), [
            'container_no' => 'HACKED-CONT',
        ]);
        $this->assertTrue(in_array($response->status(), [403, 404]));

        // Ensure container was NOT altered
        $this->assertDatabaseHas('air_import_containers', [
            'id' => $container->id,
            'container_no' => 'CONT-ORIGINAL',
        ]);
    }

    public function test_cross_company_payment_memo_update_and_delete_is_forbidden()
    {
        $tp = TradePartner::create([
            'company_id' => $this->c1->id,
            'name' => 'Payment Partner ' . uniqid(),
            'code' => 'TP-' . uniqid(),
            'type' => 'VENDOR',
        ]);

        $currency = \App\Models\Currency::first();
        $currencyId = $currency ? $currency->id : 1;

        $payment = AccountingPayment::create([
            'company_id' => $this->c1->id,
            'trade_partner_id' => $tp->id,
            'currency_id' => $currencyId,
            'payment_no' => 'PMT-' . uniqid(),
            'payment_date' => now(),
            'amount' => 500.00,
            'status' => 'Draft',
        ]);

        $memo = PaymentMemo::create([
            'company_id' => $this->c1->id,
            'payment_id' => $payment->id,
            'user_id' => $this->u1->id,
            'subject' => 'Original Payment Memo',
            'content' => 'Protected financial note',
        ]);

        // User 2 attempts update
        $this->actingAs($this->u2);
        $resUpdate = $this->putJson(route('accounting.payment.memos.update', $memo->id), [
            'subject' => 'Tampered Memo',
            'content' => 'Tampered content',
        ]);
        $this->assertTrue(in_array($resUpdate->status(), [403, 404]));

        // User 2 attempts delete
        $resDelete = $this->deleteJson(route('accounting.payment.memos.destroy', $memo->id));
        $this->assertTrue(in_array($resDelete->status(), [403, 404]));

        // Ensure memo still exists with original subject
        $this->assertDatabaseHas('payment_memos', [
            'id' => $memo->id,
            'subject' => 'Original Payment Memo',
        ]);
    }

    public function test_user_without_company_cannot_access_tenant_integrations_or_ai_credits()
    {
        $orphanUser = User::firstOrCreate(
            ['email' => 'orphan_sweep@example.com'],
            ['name' => 'Orphan User', 'company_id' => null, 'role' => 'User', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $orphanUser->company_id = null;
        $orphanUser->save();

        $this->actingAs($orphanUser);

        // Integrations index
        $resIntegration = $this->get(route('settings.integrations'));
        $resIntegration->assertStatus(403);

        // AI Credits index
        $resAi = $this->get(route('settings.ai-credits'));
        $resAi->assertStatus(403);
    }

    public function test_dropdown_options_trade_partners_are_tenant_scoped()
    {
        $tp1 = TradePartner::create([
            'company_id' => $this->c1->id,
            'name' => 'C1 Exclusive Partner ' . uniqid(),
            'code' => 'TP-' . uniqid(),
            'type' => 'AGENT',
        ]);

        $tp2 = TradePartner::create([
            'company_id' => $this->c2->id,
            'name' => 'C2 Exclusive Partner ' . uniqid(),
            'code' => 'TP-' . uniqid(),
            'type' => 'AGENT',
        ]);

        // User 1 sees TP1 but NOT TP2
        $this->actingAs($this->u1);
        $res1 = $this->getJson('/api/dropdown-options/agents');
        $res1->assertOk();
        $names1 = collect($res1->json('data'))->pluck('name')->toArray();
        $this->assertContains($tp1->name, $names1);
        $this->assertNotContains($tp2->name, $names1);

        // User 2 sees TP2 but NOT TP1
        $this->actingAs($this->u2);
        $res2 = $this->getJson('/api/dropdown-options/agents');
        $res2->assertOk();
        $names2 = collect($res2->json('data'))->pluck('name')->toArray();
        $this->assertContains($tp2->name, $names2);
        $this->assertNotContains($tp1->name, $names2);
    }
}
