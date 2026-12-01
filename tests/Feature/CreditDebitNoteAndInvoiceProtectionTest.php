<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\TradePartner;
use App\Models\Invoice;
use App\Models\Currency;
use App\Models\AccountingPayment;
use App\Models\GlAccount;
use Illuminate\Support\Facades\DB;

class CreditDebitNoteAndInvoiceProtectionTest extends TestCase
{
    protected $company;
    protected $adminUser;
    protected $partner;
    protected $usdCurrency;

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
            ['subdomain' => 'cn-test-corp'],
            ['name' => 'CN Test Corporation', 'status' => 'active', 'is_active' => true]
        );

        $this->adminUser = User::firstOrCreate(
            ['email' => 'cn_admin@test.com'],
            [
                'name' => 'CN Admin',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'is_active' => 1,
                'email_verified_at' => now(),
            ]
        );
        $this->adminUser->company_id = $this->company->id;
        $this->adminUser->status = 'Enable';
        $this->adminUser->save();

        $this->partner = TradePartner::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'CN-PART-1'],
            [
                'name' => 'Global Logistics Client',
                'type' => 'CUSTOMER',
                'status' => 'BUSINESS',
            ]
        );

        $this->usdCurrency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.000000]);
        GlAccount::firstOrCreate(['code' => '10102'], ['name' => 'ACCOUNTS RECEIVABLE - TRADE', 'type' => 'ASSET', 'is_active' => true]);
        GlAccount::firstOrCreate(['code' => '40101'], ['name' => 'OCEAN FREIGHT REVENUE', 'type' => 'REVENUE', 'is_active' => true]);
    }

    public function test_posted_invoice_hard_deletion_is_blocked_with_422()
    {
        $unique = uniqid();
        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_no' => 'INV-DEL-' . $unique,
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'total_amount' => 1000.00,
            'total_amount_usd' => 1000.00,
            'balance_amount' => 1000.00,
            'paid_amount' => 0.00,
            'exchange_rate' => 1.000000,
            'invoice_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($this->adminUser)->deleteJson(route('accounting.invoices.destroy', $invoice->id));

        $this->assertTrue(in_array($response->status(), [403, 422]), "Expected 403 or 422 but received {$response->status()}");
        $this->assertStringContainsString('Credit Note', $response->json('message'));
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }

    public function test_cancelling_invoice_with_payments_is_blocked()
    {
        $unique = uniqid();
        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_no' => 'INV-VOID-' . $unique,
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'total_amount' => 1000.00,
            'total_amount_usd' => 1000.00,
            'balance_amount' => 600.00,
            'paid_amount' => 400.00,
            'exchange_rate' => 1.000000,
            'invoice_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($this->adminUser)->postJson(route('accounting.invoices.cancel', $invoice->id), [
            'reason' => 'Customer requested cancellation after partial payment',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Credit Note', $response->json('message'));
    }

    public function test_dedicated_credit_note_and_debit_note_routes_render()
    {
        $responseCn = $this->actingAs($this->adminUser)->get(route('accounting.credit-notes.index'));
        $responseCn->assertStatus(200);

        $responseDn = $this->actingAs($this->adminUser)->get(route('accounting.debit-notes.index'));
        $responseDn->assertStatus(200);
    }

    public function test_credit_note_issuance_reduces_balance_without_mutating_original_and_updates_gl()
    {
        $unique = uniqid();
        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_no' => 'INV-ORIG-' . $unique,
            'type' => 'AR',
            'document_type' => 'INV',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'total_amount' => 1000.00,
            'total_amount_usd' => 1000.00,
            'balance_amount' => 1000.00,
            'paid_amount' => 0.00,
            'exchange_rate' => 1.000000,
            'invoice_date' => now()->toDateString(),
        ]);

        // Issue Credit Note of $200 against $1,000 invoice
        $payload = [
            'type' => 'AR',
            'document_type' => 'CN',
            'related_invoice_id' => $invoice->id,
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'exchange_rate' => 1.000000,
            'total_amount' => 200.00,
            'invoice_date' => now()->toDateString(),
            'status' => 'POSTED',
            'lines' => [
                [
                    'description' => 'Freight rate adjustment discount',
                    'qty' => 1,
                    'rate' => 200.00,
                    'amount' => 200.00,
                    'type' => 'AR',
                ]
            ],
        ];

        $response = $this->actingAs($this->adminUser)->postJson(route('accounting.invoices.store'), $payload);
        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));

        $cnInvoice = Invoice::where('related_invoice_id', $invoice->id)->where('document_type', 'CN')->first();
        $this->assertNotNull($cnInvoice);
        $this->assertEquals(200.00, (float) $cnInvoice->total_amount);

        // Verify Credit Note (segregation of duties approval so it posts to financial reports)
        $cnInvoice->update(['verification_status' => 'Verified']);

        // Verify original invoice was NOT mutated in total_amount, but balance is now $800
        $freshOrig = $invoice->fresh();
        $this->assertEquals(1000.00, (float) $freshOrig->total_amount, 'Original invoice total amount must not be mutated!');
        $this->assertEquals(800.00, (float) $freshOrig->balance_amount, 'Invoice remaining balance must be reduced to $800.00!');
        $this->assertContains(strtoupper($freshOrig->status), ['POSTED', 'PARTIAL']);

        // Verify General Ledger reflects AR credit of $200
        $glResponse = $this->actingAs($this->adminUser)->postJson(route('accounting.report.general-ledger.view'), [
            'gl_from' => '10102',
            'gl_to' => '10102',
            'period_from' => now()->subDay()->toDateString(),
            'period_to' => now()->addDay()->toDateString(),
            'report_type' => 'detail',
        ]);

        $glResponse->assertStatus(200);
        $glAccounts = $glResponse->json('accounts');
        $this->assertNotEmpty($glAccounts);

        $arAccount = collect($glAccounts)->firstWhere('code', '10102');
        $this->assertNotNull($arAccount);

        $cnTx = collect($arAccount['transactions'])->firstWhere('reference', $cnInvoice->invoice_no);
        $this->assertNotNull($cnTx, 'Credit Note transaction must appear in AR subledger!');
        $this->assertEquals(200.00, (float) $cnTx['credit'], 'Credit Note must credit Accounts Receivable!');
        $this->assertEquals(0.00, (float) $cnTx['debit']);
    }

    public function test_credit_note_cap_blocks_exceeding_original_invoice()
    {
        $unique = uniqid();
        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'invoice_no' => 'INV-CAP-' . $unique,
            'type' => 'AR',
            'document_type' => 'INV',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'total_amount' => 500.00,
            'total_amount_usd' => 500.00,
            'balance_amount' => 500.00,
            'paid_amount' => 0.00,
            'exchange_rate' => 1.000000,
            'invoice_date' => now()->toDateString(),
        ]);

        // Attempt CN of $600 against $500 invoice
        $payload = [
            'type' => 'AR',
            'document_type' => 'CN',
            'related_invoice_id' => $invoice->id,
            'bill_to_id' => $this->partner->id,
            'currency_id' => $this->usdCurrency->id,
            'exchange_rate' => 1.000000,
            'total_amount' => 600.00,
            'invoice_date' => now()->toDateString(),
            'status' => 'POSTED',
        ];

        $response = $this->actingAs($this->adminUser)->postJson(route('accounting.invoices.store'), $payload);
        $response->assertStatus(422);
        $this->assertStringContainsString('Cumulative Credit Notes', $response->json('message'));
    }
}
