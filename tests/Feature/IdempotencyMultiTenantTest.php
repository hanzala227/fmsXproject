<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\TradePartner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdempotencyMultiTenantTest extends TestCase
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

        $this->c1 = Company::firstOrCreate(['subdomain' => 'idem-c1'], ['name' => 'Idem Corp 1', 'status' => 'active']);
        $this->c2 = Company::firstOrCreate(['subdomain' => 'idem-c2'], ['name' => 'Idem Corp 2', 'status' => 'active']);

        $this->u1 = User::firstOrCreate(
            ['email' => 'idem_admin1@example.com'],
            ['name' => 'Idem Admin 1', 'company_id' => $this->c1->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u1->company_id = $this->c1->id;
        $this->u1->save();

        $this->u2 = User::firstOrCreate(
            ['email' => 'idem_admin2@example.com'],
            ['name' => 'Idem Admin 2', 'company_id' => $this->c2->id, 'role' => 'Admin', 'status' => 'Enable', 'password' => bcrypt('password')]
        );
        $this->u2->company_id = $this->c2->id;
        $this->u2->save();
    }

    /**
     * Test two companies can create invoice with identical idempotency key.
     */
    public function test_two_companies_can_use_identical_invoice_idempotency_key(): void
    {
        $tp1 = TradePartner::withoutGlobalScopes()->firstOrCreate(
            ['code' => 'IDEM-TP1', 'company_id' => $this->c1->id],
            ['name' => 'Customer 1', 'type' => 'customer']
        );
        $tp2 = TradePartner::withoutGlobalScopes()->firstOrCreate(
            ['code' => 'IDEM-TP2', 'company_id' => $this->c2->id],
            ['name' => 'Customer 2', 'type' => 'customer']
        );

        $sharedKey = 'SHARED-IDEM-' . uniqid();

        $currId = \App\Models\Currency::first()?->id ?? 1;

        $inv1 = Invoice::withoutGlobalScopes()->create([
            'company_id' => $this->c1->id,
            'document_type' => 'INV',
            'invoice_no' => 'INV-IDEM-' . uniqid(),
            'bill_to_id' => $tp1->id,
            'currency_id' => $currId,
            'type' => 'AR',
            'status' => 'Draft',
            'total_amount' => 100,
            'paid_amount' => 0,
            'balance_amount' => 100,
            'invoice_date' => now()->toDateString(),
            'idempotency_key' => $sharedKey,
        ]);

        $inv2 = Invoice::withoutGlobalScopes()->create([
            'company_id' => $this->c2->id,
            'document_type' => 'INV',
            'invoice_no' => 'INV-IDEM-' . uniqid(),
            'bill_to_id' => $tp2->id,
            'currency_id' => $currId,
            'type' => 'AR',
            'status' => 'Draft',
            'total_amount' => 200,
            'paid_amount' => 0,
            'balance_amount' => 200,
            'invoice_date' => now()->toDateString(),
            'idempotency_key' => $sharedKey,
        ]);

        $this->assertNotEquals($inv1->id, $inv2->id);
        $this->assertEquals($sharedKey, $inv1->idempotency_key);
        $this->assertEquals($sharedKey, $inv2->idempotency_key);
        $this->assertEquals($this->c1->id, $inv1->company_id);
        $this->assertEquals($this->c2->id, $inv2->company_id);
    }

    /**
     * Test frexo extraction runs allow identical idempotency token for different companies.
     */
    public function test_two_companies_can_use_identical_frexo_idempotency_token(): void
    {
        $sharedToken = 'FREXO-IDEM-' . uniqid();

        $id1 = DB::table('frexo_extraction_runs')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'company_id' => $this->c1->id,
            'user_id' => $this->u1->id,
            'module' => 'ocean-import',
            'schema_version' => 'v1',
            'status' => 'completed',
            'idempotency_token' => $sharedToken,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $id2 = DB::table('frexo_extraction_runs')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'company_id' => $this->c2->id,
            'user_id' => $this->u2->id,
            'module' => 'ocean-import',
            'schema_version' => 'v1',
            'status' => 'completed',
            'idempotency_token' => $sharedToken,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertNotEquals($id1, $id2);
    }
}
