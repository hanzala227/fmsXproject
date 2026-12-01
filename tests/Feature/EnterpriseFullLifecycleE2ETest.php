<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Models\User;
use App\Models\Office;
use App\Models\GLCode;
use App\Models\BillingCode;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\TradePartner;
use App\Models\OceanBooking;
use App\Models\OceanExport;
use App\Models\Charge;
use App\Models\Invoice;
use App\Models\AccountingPayment;
use App\Models\AccountingJournal;
use App\Models\AccountingBlockDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EnterpriseFullLifecycleE2ETest extends TestCase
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

    public function test_enterprise_full_lifecycle_e2e_workflow()
    {
        auth()->logout();
        $unique = uniqid();

        // =========================================================================
        // STAGE 1: TENANT ONBOARDING & REGISTRATION
        // =========================================================================
        $regEmail = "cfo_{$unique}@enterprise-global.com";
        $companyName = "Enterprise Global Logistics {$unique}";
        
        $regResponse = $this->post('/register/hidden/admin/fms/regiser', [
            'name' => 'Managing Director',
            'company_name' => $companyName,
            'email' => $regEmail,
            'password' => 'EnterpriseSecret2026!',
            'password_confirmation' => 'EnterpriseSecret2026!',
        ]);

        $regResponse->assertSessionHasNoErrors();
        $regResponse->assertRedirect('/dashboard');

        $user = User::withoutGlobalScope('tenant')->where('email', $regEmail)->first();
        $this->assertNotNull($user, 'New registered tenant user was not created');
        $company = Company::find($user->company_id);
        $this->assertNotNull($company, 'New tenant company was not created');

        // =========================================================================
        // STAGE 2: VERIFY AUTOMATED TENANT PROVISIONING (GATE 1)
        // =========================================================================
        $this->assertEquals('active', $company->status);

        // Verify Head Office created
        $headOffice = Office::withoutGlobalScope('tenant')
            ->where('company_id', $company->id)
            ->where('code', 'HQ')
            ->first();
        $this->assertNotNull($headOffice, 'Tenant Head Office must be auto-provisioned');

        // Verify 45+ GL Codes provisioned
        $glCount = GLCode::where('company_id', $company->id)->count();
        $this->assertGreaterThanOrEqual(45, $glCount, 'Tenant must be provisioned with at least 45 GL chart-of-accounts');

        // Verify 15+ Billing Codes provisioned
        $billingCodesCount = BillingCode::withoutGlobalScope('tenant')
            ->where('company_id', $company->id)
            ->count();
        $this->assertGreaterThanOrEqual(15, $billingCodesCount, 'Tenant must be provisioned with standard billing codes');

        // Verify Baseline Currency Rates provisioned
        $currencyRateCount = CurrencyRate::where('company_id', $company->id)->count();
        $this->assertGreaterThanOrEqual(4, $currencyRateCount, 'Tenant must have baseline currency rates provisioned');

        // =========================================================================
        // STAGE 3: OPERATIONAL OCEAN EXPORT SHIPMENT & ATOMIC SEQUENCE LOCKING
        // =========================================================================
        $this->actingAs($user);

        // Create Customer & Carrier Trade Partners
        $customer = TradePartner::create([
            'company_id' => $company->id,
            'code' => 'CLI-' . strtoupper($unique),
            'name' => 'Acme Global Imports Inc',
            'type' => 'CUSTOMER',
            'status' => 'BUSINESS',
            'is_active' => true,
        ]);

        $carrier = TradePartner::create([
            'company_id' => $company->id,
            'code' => 'MSC-' . strtoupper($unique),
            'name' => 'Mediterranean Shipping Company',
            'type' => 'CARRIER',
            'status' => 'BUSINESS',
            'is_active' => true,
        ]);

        $booking = OceanBooking::create([
            'company_id' => $company->id,
            'booking_no' => 'BK-' . strtoupper($unique),
            'carrier_id' => $carrier->id,
            'shipper_id' => $customer->id,
            'consignee_id' => $customer->id,
            'office_id' => $headOffice->id,
            'vessel_name' => 'MSC LORETTO',
            'voyage_no' => '2611W',
            'port_of_loading' => 'Port of Karachi',
            'port_of_discharge' => 'Port of Rotterdam',
            'etd' => now()->toDateString(),
            'eta' => now()->addDays(20)->toDateString(),
            'status' => 'CONFIRMED',
        ]);

        $oceanExport = OceanExport::create([
            'company_id' => $company->id,
            'file_no' => 'MOE-' . date('ym') . '-' . rand(1000, 9999),
            'ocean_booking_id' => $booking->id,
            'office_id' => $headOffice->id,
            'mbl_no' => 'MSCU' . rand(1000000, 9999999),
            'carrier_id' => $carrier->id,
            'shipper_id' => $customer->id,
            'consignee_id' => $customer->id,
            'status' => 'ACTIVE',
            'created_by' => $user->id,
        ]);

        $usdCurrency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]);
        $pkrCurrency = Currency::firstOrCreate(['code' => 'PKR'], ['name' => 'Pakistani Rupee', 'symbol' => '₨', 'exchange_rate' => 280.0]);

        // Attach AR & AP Charges to Ocean Export
        $arCharge = Charge::create([
            'company_id' => $company->id,
            'chargeable_type' => OceanExport::class,
            'chargeable_id' => $oceanExport->id,
            'charge_code' => 'OFR',
            'charge_name' => 'Ocean Freight Revenue',
            'type' => 'AR',
            'bill_to_id' => $customer->id,
            'currency_id' => $usdCurrency->id,
            'rate' => 2500.00,
            'qty' => 1,
            'amount' => 2500.00,
            'total_amount' => 2500.00,
            'is_invoiced' => false,
        ]);

        $apCharge = Charge::create([
            'company_id' => $company->id,
            'chargeable_type' => OceanExport::class,
            'chargeable_id' => $oceanExport->id,
            'charge_code' => 'OFC',
            'charge_name' => 'Ocean Freight Cost',
            'type' => 'AP',
            'bill_to_id' => $carrier->id,
            'currency_id' => $usdCurrency->id,
            'rate' => 1800.00,
            'qty' => 1,
            'amount' => 1800.00,
            'total_amount' => 1800.00,
            'is_invoiced' => false,
        ]);

        // =========================================================================
        // STAGE 4: AR INVOICE GENERATION & CHARGE TRACEABILITY
        // =========================================================================
        $invoice = Invoice::create([
            'company_id' => $company->id,
            'invoice_no' => 'INV-E2E-' . strtoupper($unique),
            'document_type' => 'INV',
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'invoice_date' => now()->subDays(5)->toDateString(),
            'bill_to_id' => $customer->id,
            'office_id' => $headOffice->id,
            'currency_id' => $usdCurrency->id,
            'exchange_rate' => 275.000000, // Booked at 275 PKR/USD
            'subtotal' => 2500.00,
            'total_amount' => 2500.00,
            'total_amount_usd' => 2500.00,
            'balance_amount' => 2500.00,
            'paid_amount' => 0.00,
            'invoiceable_type' => OceanExport::class,
            'invoiceable_id' => $oceanExport->id,
            'created_by' => $user->id,
        ]);

        $arCharge->update([
            'is_invoiced' => true,
            'invoice_no' => $invoice->invoice_no,
            'invoice_date' => $invoice->invoice_date,
        ]);

        $this->assertEquals(2500.00, $invoice->balance_amount);
        $this->assertTrue((bool)$arCharge->fresh()->is_invoiced);

        // =========================================================================
        // STAGE 5: CROSS-CURRENCY PAYMENT & REALIZED FX GAIN/LOSS AUTO-POSTING
        // =========================================================================
        $bankId = DB::table('banks')->insertGetId([
            'company_id' => $company->id,
            'bank_name' => 'Citibank USD Operating A/C ' . $unique,
            'initial_amount' => 500000.00,
            'currency' => 'PKR',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Ensure core GL subledger accounts exist
        \App\Models\GlAccount::firstOrCreate(['code' => '10102'], ['name' => 'ACCOUNTS RECEIVABLE - TRADE', 'type' => 'ASSET', 'is_active' => true]);
        \App\Models\GlAccount::firstOrCreate(['code' => '40800'], ['name' => 'REALIZED FX GAIN', 'type' => 'REVENUE', 'is_active' => true]);
        \App\Models\GlAccount::firstOrCreate(['code' => '50800'], ['name' => 'REALIZED FX LOSS', 'type' => 'EXPENSE', 'is_active' => true]);

        // Settle $2,500 USD with PKR payment at settlement rate 280.00 PKR/USD (Gain of 5.00 PKR/USD)
        $settlementRate = 280.000000;
        $settlementPkr = 2500.00 * $settlementRate; // 700,000 PKR

        $payResponse = $this->postJson(route('accounting.payment.store'), [
            'type' => 'RECEIVED',
            'payment_no' => 'PAY-E2E-' . $unique,
            'invoice_id' => $invoice->id,
            'trade_partner_id' => $customer->id,
            'currency_id' => $pkrCurrency->id,
            'exchange_rate' => $settlementRate,
            'amount' => $settlementPkr,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Bank Transfer',
            'bank_name' => 'Citibank USD Operating A/C ' . $unique,
            'bank_id' => $bankId,
            'reference_no' => 'WIRE-REF-' . $unique,
            'notes' => 'Settlement in full via cross-currency PKR transfer',
            'invoices' => [
                [
                    'invoice_id' => $invoice->id,
                    'paid_amount' => 2500.00,
                    'settlement_amount' => $settlementPkr,
                ]
            ],
        ]);

        $payResponse->assertStatus(200);

        // Assert invoice is fully settled
        $invoiceFresh = $invoice->fresh();
        $this->assertEquals(0.00, (float)$invoiceFresh->balance_amount);
        $this->assertEquals(2500.00, (float)$invoiceFresh->paid_amount);

        // Verify Realized FX Gain GL Posting
        $fxGainJournal = AccountingJournal::where('company_id', $company->id)
            ->where('entry_type', 'FX_ADJUSTMENT')
            ->where('description', 'like', "%{$invoice->invoice_no}%")
            ->first();
        $this->assertNotNull($fxGainJournal, 'Realized FX Gain/Loss journal entry must be auto-posted upon cross-currency settlement');

        // =========================================================================
        // STAGE 6: FINANCIAL JOB COSTING LOCK & FINANCIAL PERIOD CLOSING
        // =========================================================================
        // 1. Lock the shipment financially
        $lockResponse = $this->postJson(route('shipments.financial-lock.toggle'), [
            'shipment_type' => 'OceanExport',
            'shipment_id' => $oceanExport->id,
            'lock' => true,
            'reason' => 'Vessel sailed and all final invoices posted & reconciled.',
        ]);
        $lockResponse->assertStatus(200);
        $this->assertTrue((bool)$oceanExport->fresh()->is_financially_locked);

        // 2. Assert ordinary operator is blocked from modifying locked shipment
        $clerkUser = User::create([
            'name' => 'Operations Clerk',
            'email' => "clerk_{$unique}@enterprise-global.com",
            'password' => Hash::make('password123'),
            'company_id' => $company->id,
            'role' => 'User',
            'status' => 'Enable',
            'is_active' => 1,
            'email_verified_at' => now(),
        ]);

        $tamperResponse = $this->actingAs($clerkUser)->putJson(route('ocean-export.update', $oceanExport->id), [
            'file_no' => $oceanExport->file_no,
            'mbl_no' => 'TAMPERED-MBL',
            'shipper_id' => $customer->id,
        ]);
        $tamperResponse->assertStatus(403);

        // 3. Block Accounting Period Date
        AccountingBlockDate::create([
            'company_id' => $company->id,
            'office_id' => $headOffice->id,
            'block_date' => now()->toDateString(),
            'notes' => 'Q4 Audit Period Final Close',
        ]);

        // Verify attempting to create invoice in blocked period is rejected
        $blockedInvoiceAttempt = $this->actingAs($user)->postJson(route('accounting.invoices.store'), [
            'invoice_date' => now()->subDay()->toDateString(),
            'bill_to_id' => $customer->id,
            'currency_id' => $usdCurrency->id,
            'total_amount' => 1000.00,
            'type' => 'AR',
            'office_id' => $headOffice->id,
        ]);
        $blockedInvoiceAttempt->assertStatus(403);

        // 4. Assert Financial Reports Balance to $0.00 Variance
        $tbResp = $this->actingAs($user)->postJson(route('accounting.report.trial-balance.view'), [
            'period_from' => now()->subYear()->toDateString(),
            'period_to' => now()->addYear()->toDateString(),
        ]);
        $tbResp->assertStatus(200);
        $this->assertTrue($tbResp->json('success'));
        $this->assertTrue($tbResp->json('summary.is_balanced'), 'Trial balance must be balanced');
        $this->assertEqualsWithDelta(
            $tbResp->json('summary.total_debit'),
            $tbResp->json('summary.total_credit'),
            0.01,
            'Total debits must equal total credits with $0.00 variance'
        );

        $bsResp = $this->actingAs($user)->postJson(route('accounting.report.balance-sheet.view'), [
            'as_of_date' => now()->toDateString(),
        ]);
        $bsResp->assertStatus(200);
        $this->assertTrue($bsResp->json('success'));
        $this->assertTrue($bsResp->json('summary.is_balanced'), 'Balance sheet must report balanced');
        $this->assertEquals(0.00, (float)$bsResp->json('summary.variance'), 'Balance Sheet variance must be exactly 0.00');
    }
}
