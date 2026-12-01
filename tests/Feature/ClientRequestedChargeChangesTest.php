<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\TradePartner;
use App\Models\Currency;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\AirExport;
use App\Models\AirImport;
use App\Models\AirBooking;
use App\Models\OceanBooking;
use App\Models\AccountingPayment;
use App\Services\DocumentSequenceService;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class ClientRequestedChargeChangesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $adminUser;
    protected Company $company;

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

        $this->company = Company::firstOrCreate(
            ['id' => 1],
            ['name' => 'Main Freight Tenant', 'code' => 'MFT']
        );

        $this->adminUser = User::where('email', 'sardar@gmail.com')->first() 
            ?? User::where('role', 'Admin')->first()
            ?? User::firstOrCreate(
                ['email' => 'admin_test_qa@silkfreight.com'],
                [
                    'name' => 'QA Admin',
                    'password' => bcrypt('password'),
                    'company_id' => $this->company->id,
                    'role' => 'Admin',
                ]
            );
    }

    /**
     * Requirement: Booking number must be 5 digits (e.g. MOE-YYMM00001).
     */
    public function test_booking_number_generation_produces_5_digits()
    {
        $bookingNo = DocumentSequenceService::generateBookingNo('MOE', OceanExport::class);
        $ym = date('ym');
        $this->assertMatchesRegularExpression('/^MOE-' . $ym . '\d{5}$/', $bookingNo);
    }

    /**
     * Requirement: Auto document type based on currency + transaction type:
     * - USD + Receivable -> DN
     * - BDT + Receivable -> INV
     * - Payable (any currency) -> CN
     */
    public function test_auto_document_type_rules()
    {
        $service = app(InvoiceGenerationService::class);
        $partner = TradePartner::firstOrCreate(
            ['code' => 'TEST-AUTO-TYPE-TP'],
            ['name' => 'Test Partner', 'type' => 'CUSTOMER', 'company_id' => $this->company->id]
        );

        // USD + Receivable -> DN
        $docTypeUSD = $service->determineDocumentType($partner->id, 'AR', 'Export', 'Sea', null, 'USD');
        $this->assertEquals('DN', $docTypeUSD);

        // BDT + Receivable -> INV
        $docTypeBDT = $service->determineDocumentType($partner->id, 'AR', 'Export', 'Sea', null, 'BDT');
        $this->assertEquals('INV', $docTypeBDT);

        // Payable -> CN
        $docTypeAP = $service->determineDocumentType($partner->id, 'AP', 'Export', 'Sea', null, 'USD');
        $this->assertEquals('CN', $docTypeAP);
    }

    /**
     * Requirement: Admin approval for AP G&A Expense sets status to Verified.
     */
    public function test_admin_can_approve_ap_expense()
    {
        $currency = Currency::where('code', 'USD')->first() ?? Currency::first();
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Vendor Test', 'company_id' => $this->company->id]);

        $expense = Invoice::create([
            'company_id' => $this->company->id,
            'type' => 'AP',
            'status' => 'DRAFT',
            'verification_status' => 'Pending Verification',
            'invoice_no' => 'GA-EXP-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'bill_to_id' => $partner->id,
            'currency_id' => $currency->id,
            'total_amount' => 500,
            'balance_amount' => 500,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson(route('accounting.ga-expense.approve', $expense->id));

        $response->assertOk();
        $this->assertEquals('Verified', $expense->fresh()->verification_status);
        $this->assertEquals($this->adminUser->id, $expense->fresh()->verified_by);
    }

    /**
     * Requirement: Payment restrictions block unverified invoices with exact error:
     * "This document requires verification before payment can be processed."
     */
    public function test_payment_blocked_for_unverified_invoice_with_exact_message()
    {
        $currency = Currency::where('code', 'USD')->first() ?? Currency::first();
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Partner Test', 'company_id' => $this->company->id]);

        $unverifiedInvoice = Invoice::create([
            'company_id' => $this->company->id,
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Pending Verification',
            'invoice_no' => 'INV-UNVERIFIED-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'bill_to_id' => $partner->id,
            'currency_id' => $currency->id,
            'total_amount' => 1000,
            'balance_amount' => 1000,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson(route('accounting.payment.store'), [
                'type' => 'RECEIVED',
                'trade_partner_id' => $partner->id,
                'invoice_id' => $unverifiedInvoice->id,
                'amount' => 500,
                'payment_no' => 'RCV-' . uniqid(),
                'payment_date' => now()->toDateString(),
                'payment_method' => 'Bank Transfer',
                'currency_id' => $currency->id,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString(
            'This document requires verification before payment can be processed.',
            json_encode($response->json('errors'))
        );
    }

    /**
     * Requirement: Save on update returns to edit page (stay on edit page, not main menu).
     */
    public function test_save_on_invoice_redirects_to_edit_page()
    {
        $currency = Currency::where('code', 'USD')->first() ?? Currency::first();
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Partner Test', 'company_id' => $this->company->id]);

        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'type' => 'AR',
            'status' => 'DRAFT',
            'verification_status' => 'Pending Verification',
            'invoice_no' => 'INV-EDIT-TEST-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'bill_to_id' => $partner->id,
            'currency_id' => $currency->id,
            'total_amount' => 200,
            'balance_amount' => 200,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->put(route('accounting.invoices.update', $invoice->id), [
                'bill_to_id' => $partner->id,
                'type' => 'AR',
                'invoice_date' => now()->toDateString(),
                'currency_id' => $currency->id,
                'total_amount' => 200,
                'status' => 'DRAFT',
            ]);

        $response->assertRedirect(route('accounting.invoices.edit', $invoice->id));
    }

    /**
     * Requirement: Invoice list view renders without error and eager loads verifier.
     */
    public function test_invoice_list_view_renders_verified_by_column()
    {
        $currency = Currency::where('code', 'USD')->first() ?? Currency::first();
        $partner = TradePartner::first() ?? TradePartner::create(['name' => 'Partner Test', 'company_id' => $this->company->id]);

        Invoice::create([
            'company_id' => $this->company->id,
            'type' => 'AR',
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'verified_by' => $this->adminUser->id,
            'verified_at' => now(),
            'invoice_no' => 'INV-VERIFIER-TEST-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'bill_to_id' => $partner->id,
            'currency_id' => $currency->id,
            'total_amount' => 300,
            'balance_amount' => 300,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('accounting.invoices.index'));

        $response->assertOk();
        $response->assertSee('Verified By');
        $response->assertSee($this->adminUser->name);
    }

    /**
     * Requirement: Saving a shipment from any tab (e.g. container) retains the tab after redirect.
     */
    public function test_shipment_edit_retains_active_tab_across_modules()
    {
        // 1. Ocean Import
        $oceanImport = OceanImport::first();
        if ($oceanImport) {
            $resp = $this->actingAs($this->adminUser)
                ->put(route('ocean-import.update', $oceanImport->id), [
                    'file_no' => $oceanImport->file_no,
                    'mbl_no' => $oceanImport->mbl_no,
                    'office_id' => $oceanImport->office_id,
                    'active_tab' => 'container',
                ]);
            $resp->assertRedirect(route('ocean-import.edit', ['ocean_import' => $oceanImport->id, 'tab' => 'container']));
            $resp->assertSessionHas('active_tab', 'container');
        }

        // 2. Ocean Export
        $oceanExport = OceanExport::first();
        if ($oceanExport) {
            $uniqueMbl = 'OE-TAB-' . rand(10000, 99999);
            $resp = $this->actingAs($this->adminUser)
                ->put(route('ocean-export.update', $oceanExport->id), [
                    'file_no' => $oceanExport->file_no,
                    'mbl_no' => $uniqueMbl,
                    'office_id' => $oceanExport->office_id,
                    'active_tab' => 'container',
                ]);
            $resp->assertRedirect(route('ocean-export.edit', ['ocean_export' => $oceanExport->id, 'tab' => 'container']));
            $resp->assertSessionHas('active_tab', 'container');
        }

        // 3. Air Import
        $airImport = AirImport::first();
        if ($airImport) {
            $resp = $this->actingAs($this->adminUser)
                ->put(route('air-import.update', $airImport->id), [
                    'file_no' => $airImport->file_no,
                    'mawb_no' => $airImport->mawb_no,
                    'office_id' => $airImport->office_id,
                    'active_tab' => 'charges',
                ]);
            $resp->assertRedirect(route('air-import.edit', ['air_import' => $airImport->id, 'tab' => 'charges']));
            $resp->assertSessionHas('active_tab', 'charges');
        }

        // 4. Air Export
        $airExport = AirExport::first();
        if ($airExport) {
            $resp = $this->actingAs($this->adminUser)
                ->put(route('air-export.update', $airExport->id), [
                    'file_no' => $airExport->file_no,
                    'mawb_no' => $airExport->mawb_no,
                    'office_id' => $airExport->office_id,
                    'active_tab' => 'charges',
                ]);
            $resp->assertRedirect(route('air-export.edit', ['air_export' => $airExport->id, 'tab' => 'charges']));
            $resp->assertSessionHas('active_tab', 'charges');
        }

        // 5. Truck Shipment
        $truck = \App\Models\TruckShipment::first();
        if ($truck) {
            $resp = $this->actingAs($this->adminUser)
                ->put(route('truck.update', $truck->id), [
                    'file_no' => $truck->file_no,
                    'office_id' => $truck->office_id,
                    'active_tab' => 'container',
                ]);
            $resp->assertRedirect(route('truck.edit', ['truck_shipment' => $truck->id, 'tab' => 'container']));
            $resp->assertSessionHas('active_tab', 'container');
        }

        // 6. Ocean Booking
        $booking = OceanBooking::first();
        if ($booking) {
            $resp = $this->actingAs($this->adminUser)
                ->put(route('ocean-bookings.update', $booking->id), [
                    'booking_no' => $booking->booking_no,
                    'booking_date' => $booking->booking_date ?? now()->toDateString(),
                    'status' => $booking->status ?? 'Draft',
                    'active_tab' => 'accounting',
                ]);
            $resp->assertRedirect(route('ocean-bookings.edit', ['id' => $booking->id, 'tab' => 'accounting']));
            $resp->assertSessionHas('active_tab', 'accounting');
        }
    }
}
