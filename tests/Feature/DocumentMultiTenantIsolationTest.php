<?php

namespace Tests\Feature;

use App\Models\AccountingPayment;
use App\Models\Company;
use App\Models\PaymentDocument;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentMultiTenantIsolationTest extends TestCase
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

    public function test_user_cannot_download_other_company_payment_document()
    {
        Storage::fake('public');

        $compA = Company::firstOrCreate(['name' => 'Company A Freight'], ['status' => 'active']);
        $compB = Company::firstOrCreate(['name' => 'Company B Freight'], ['status' => 'active']);

        $userB = User::firstOrCreate(['email' => 'user_b_tenant@example.com'], [
            'name' => 'User B',
            'password' => bcrypt('password123'),
            'company_id' => $compB->id,
            'role' => 'Operator',
            'status' => 'Enable',
        ]);
        $userB->status = 'Enable';
        $userB->save();

        $partnerA = \App\Models\TradePartner::withoutTenant()->firstOrCreate(
            ['company_id' => $compA->id, 'code' => 'CLI-DOC-A'],
            ['name' => 'Doc Client A', 'print_name' => 'Doc Client A', 'type' => 'CLIENT', 'country_id' => 1]
        );

        $paymentA = AccountingPayment::withoutTenant()->create([
            'company_id' => $compA->id,
            'trade_partner_id' => $partnerA->id,
            'payment_no' => 'PAY-SEC-A-01',
            'type' => 'RECEIVED',
            'payment_date' => now()->format('Y-m-d'),
            'amount' => 500,
            'amount_usd' => 500,
            'exchange_rate' => 1.0,
            'currency_id' => 1,
            'payment_method' => 'CASH',
            'status' => 'POSTED',
        ]);

        Storage::disk('public')->put('payments/documents/secret_slip.pdf', 'CONFIDENTIAL BANK DATA');

        $docA = PaymentDocument::create([
            'payment_id' => $paymentA->id,
            'file_name' => 'secret_slip.pdf',
            'file_path' => 'payments/documents/secret_slip.pdf',
            'file_extension' => 'pdf',
            'file_size' => 1024,
            'uploaded_by' => 1,
        ]);

        try {
            // User B from Company B attempts to download Company A's document
            $response = $this->actingAs($userB)->get(route('accounting.payment.documents.download', $docA->id));
            $response->assertStatus(403);

            // User B attempts to delete Company A's document
            $delResponse = $this->actingAs($userB)->deleteJson(route('accounting.payment.documents.destroy', $docA->id));
            $delResponse->assertStatus(403);

            // User A from Company A can download their own document
            $userA = User::withoutGlobalScope('tenant')->where('email', 'user_a_owner@example.com')->first();
            if (!$userA) {
                $userA = User::create([
                    'email' => 'user_a_owner@example.com',
                    'name' => 'User A',
                    'password' => bcrypt('password123'),
                    'company_id' => $compA->id,
                    'role' => 'Operator',
                    'status' => 'Enable',
                ]);
            } else {
                $userA->update([
                    'company_id' => $compA->id,
                    'status' => 'Enable',
                ]);
            }

            $ownResponse = $this->actingAs($userA)->get(route('accounting.payment.documents.download', $docA->id));
            $ownResponse->assertStatus(200);
        } finally {
            $docA->forceDelete();
            $paymentA->forceDelete();
        }
    }
}
