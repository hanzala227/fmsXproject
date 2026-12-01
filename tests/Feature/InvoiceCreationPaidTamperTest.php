<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\TradePartner;
use App\Models\User;
use Tests\TestCase;

class InvoiceCreationPaidTamperTest extends TestCase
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

    public function test_new_invoice_ignores_tampered_paid_amount_and_locks_balance_to_total()
    {
        $company = Company::firstOrCreate(['name' => 'Demo Shipping Co'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'admin_tamper_test@example.com'], [
            'name' => 'Admin Tamper',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $partner = TradePartner::withoutTenant()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'CLI-TAMPER-01'],
            ['name' => 'Tamper Client', 'print_name' => 'Tamper Client', 'type' => 'CLIENT', 'country_id' => 1]
        );

        // 1. Attempting to create invoice with status PAID is rejected by validation
        $rejResponse = $this->actingAs($user)->postJson(route('accounting.invoices.store'), [
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_date' => now()->format('Y-m-d'),
            'currency_id' => 1,
            'subtotal' => 1000.00,
            'tax_total' => 0.00,
            'total_amount' => 1000.00,
            'status' => 'PAID',
        ]);
        $rejResponse->assertStatus(422);
        $rejResponse->assertJsonValidationErrors(['status']);

        // 2. Attempting to tamper paid_amount is neutralized to 0
        $response = $this->actingAs($user)->postJson(route('accounting.invoices.store'), [
            'type' => 'AR',
            'bill_to_id' => $partner->id,
            'invoice_date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(30)->format('Y-m-d'),
            'currency_id' => 1,
            'subtotal' => 1000.00,
            'tax_total' => 0.00,
            'total_amount' => 1000.00,
            'paid_amount' => 1000.00,
            'balance_amount' => 0.00,
            'status' => 'POSTED',
        ]);

        $response->assertStatus(200);
        $invoiceId = $response->json('invoice.id');
        $this->assertNotNull($invoiceId);

        $invoice = Invoice::withoutTenant()->find($invoiceId);
        try {
            // Must strictly be 0 paid, full balance, and POSTED status
            $this->assertEquals(0.00, (float) $invoice->paid_amount);
            $this->assertEquals(1000.00, (float) $invoice->balance_amount);
            $this->assertEquals('POSTED', $invoice->status);
        } finally {
            $invoice->forceDelete();
        }
    }
}
