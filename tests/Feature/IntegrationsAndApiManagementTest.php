<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class IntegrationsAndApiManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected $company;
    protected $tenantAdmin;
    protected $superAdmin;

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

        $this->company = Company::first();
        if (!$this->company) {
            $this->company = Company::create([
                'name' => 'Integration Test Company',
                'code' => 'TINT-TEST',
                'status' => 'active',
                'subscription_status' => 'active',
            ]);
        }

        $this->tenantAdmin = User::where('company_id', $this->company->id)->where('role', '!=', 'SuperAdmin')->first()
            ?? User::where('role', '!=', 'SuperAdmin')->first();

        $this->superAdmin = User::where('role', 'SuperAdmin')->first()
            ?? User::first();
    }

    public function test_superadmin_can_view_api_keys_and_filter_by_company()
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('super-admin.integrations.api-keys', ['company_id' => $this->company->id]));

        $response->assertStatus(200);
        $response->assertSee('API Keys & Webhooks Console', false);
        $response->assertSee('All Companies / Tenants', false);
        $response->assertSee($this->company->name, false);
    }

    public function test_superadmin_test_webhook_ping_endpoint()
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('super-admin.integrations.test-webhook-ping'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }

    public function test_tenant_admin_can_access_settings_integrations()
    {
        $response = $this->actingAs($this->tenantAdmin)
            ->get(route('settings.integrations'));

        $response->assertStatus(200);
        $response->assertSee('Integrations & API Management', false);
        $response->assertSee('Organization Secret API Key', false);
        $response->assertSee('Webhook Ingestion URL', false);
    }

    public function test_tenant_admin_can_ping_and_regenerate_api_key()
    {
        $pingResponse = $this->actingAs($this->tenantAdmin)
            ->postJson(route('settings.integrations.test-ping'));

        $pingResponse->assertStatus(200);
        $pingResponse->assertJson(['success' => true]);

        $oldKey = $this->company->fresh()->api_key;

        $regenResponse = $this->actingAs($this->tenantAdmin)
            ->post(route('settings.integrations.regenerate-key'));

        $regenResponse->assertRedirect();
        $this->assertNotEquals($oldKey, $this->company->fresh()->api_key);
    }

    public function test_superadmin_can_view_ai_settings_and_test_connectivity()
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('super-admin.ai-settings.index'));

        $response->assertStatus(200);
        $response->assertSee('Truly Universal AI Engine', false);
        $response->assertSee('Test Connectivity', false);
        $response->assertSee('AI Configuration Tester', false);
    }

    public function test_system_health_check_endpoint()
    {
        $response = $this->getJson(route('sys.health-check'));

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'ok',
            'version' => 'v2.4.0',
            'database' => [
                'connected' => true,
            ],
            'storage' => [
                'writable' => true,
            ],
        ]);
    }

    public function test_document_print_branding_and_formats()
    {
        $invoice = \App\Models\Invoice::first();
        if (!$invoice) {
            $invoice = \App\Models\Invoice::create([
                'company_id' => $this->company->id,
                'invoice_no' => 'INV-TEST-PRNT-01',
                'invoice_date' => now(),
                'type' => 'AR',
                'document_type' => 'INV',
                'status' => 'POSTED',
                'currency' => 'USD',
                'total_amount' => 1500.00,
                'paid_amount' => 0.00,
                'balance_amount' => 1500.00,
            ]);
        }

        // Test Freight Invoice Print
        $frtResponse = $this->actingAs($this->tenantAdmin)
            ->get(route('accounting.invoices.print', ['invoice' => $invoice, 'format' => 'freight', 'auto' => 0]));
        $frtResponse->assertStatus(200);
        $frtResponse->assertSee('FREIGHT INVOICE', false);
        $frtResponse->assertSee('PAYMENT INSTRUCTIONS (BDT ACCOUNT)', false);
        $frtResponse->assertSee('PAYMENT INSTRUCTIONS (USD ACCOUNT)', false);

        // Test Debit Note Print
        $dnResponse = $this->actingAs($this->tenantAdmin)
            ->get(route('accounting.invoices.print', ['invoice' => $invoice, 'format' => 'dn', 'auto' => 0]));
        $dnResponse->assertStatus(200);
        $dnResponse->assertSee('DEBIT NOTE', false);

        // Test Credit Note Print
        $cnResponse = $this->actingAs($this->tenantAdmin)
            ->get(route('accounting.invoices.print', ['invoice' => $invoice, 'format' => 'cn', 'auto' => 0]));
        $cnResponse->assertStatus(200);
        $cnResponse->assertSee('CREDIT NOTE', false);

        // Test Vendor Bill Print
        $billResponse = $this->actingAs($this->tenantAdmin)
            ->get(route('accounting.invoices.print', ['invoice' => $invoice, 'format' => 'vendor', 'auto' => 0]));
        $billResponse->assertStatus(200);
        $billResponse->assertSee('PAYMENT VOUCHER', false);
    }
}
