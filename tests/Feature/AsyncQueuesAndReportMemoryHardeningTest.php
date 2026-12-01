<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\TradePartner;
use App\Models\EdiTransmission;
use App\Jobs\SendDocumentEmailJob;
use App\Jobs\DispatchCarrierEdiJob;
use App\Services\Edi\Transmission\CarrierEdiDispatcher;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

class AsyncQueuesAndReportMemoryHardeningTest extends TestCase
{
    protected $company;
    protected $user;
    protected $customer;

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
            ['subdomain' => 'queue-test-corp'],
            [
                'name' => 'Queue Hardening Corp',
                'email' => 'admin@queuecorp.test',
                'status' => 'active',
            ]
        );
        $this->company->update([
            'smtp_host' => 'smtp.mailtrap.io',
            'smtp_port' => 2525,
            'smtp_username' => 'test_user',
            'smtp_password' => Crypt::encryptString('secret123'),
            'smtp_encryption' => 'tls',
            'from_address' => 'noreply@queuecorp.test',
            'from_name' => 'Queue Corp',
        ]);

        $this->user = User::firstOrCreate(
            ['email' => 'queue_admin@queuecorp.test'],
            [
                'name' => 'Queue Admin',
                'password' => bcrypt('password123'),
                'company_id' => $this->company->id,
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );
        $this->user->update(['email_verified_at' => now()]);

        $this->customer = TradePartner::firstOrCreate(
            ['name' => 'Queue Test Importer', 'company_id' => $this->company->id],
            ['code' => 'QIMP01', 'type' => 'CUSTOMER', 'currency_id' => 1]
        );
    }

    /**
     * Task 6.1 Verification:
     * Convert Synchronous Document Emailing to Background Queues.
     * Moving synchronous Mail::send to queued job with 3 retries and exponential backoff.
     * Controller returns immediate HTTP 200 without waiting on SMTP latency.
     */
    public function test_document_email_is_dispatched_to_background_queue()
    {
        Queue::fake([SendDocumentEmailJob::class]);

        $fakePdf = base64_encode('%PDF-1.4 sample pdf content for testing queued email delivery long enough to pass min check ' . str_repeat('A', 150));

        $response = $this->actingAs($this->user)->postJson(route('documents.email'), [
            'to' => 'customer@client.test',
            'cc' => 'billing@client.test, ops@freight.test',
            'subject' => 'Invoice INV-2026-9999 Delivery',
            'body' => 'Please find attached your freight invoice.',
            'pdf_base64' => $fakePdf,
            'document_name' => 'INV-2026-9999',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Document email queued successfully for background delivery!',
        ]);

        Queue::assertPushed(SendDocumentEmailJob::class, function ($job) {
            return $job->to === 'customer@client.test'
                && count($job->ccList) === 2
                && $job->subject === 'Invoice INV-2026-9999 Delivery'
                && $job->tries === 3
                && $job->backoff === [10, 30, 60];
        });
    }

    /**
     * Task 6.2 Verification:
     * Move Carrier EDI Transmissions & Webhooks to Queues.
     * Queue all AS2, SFTP, and API transmissions to ocean carriers.
     * Dispatches to queue without blocking HTTP request; processes delivery asynchronously.
     */
    public function test_carrier_edi_transmission_is_dispatched_to_queue_and_processed()
    {
        Queue::fake([DispatchCarrierEdiJob::class]);

        $shipment = OceanExport::create([
            'company_id' => $this->company->id,
            'file_no' => 'OE-EDI-' . uniqid(),
            'booking_no' => 'BKG-EDI-' . uniqid(),
            'mbl_no' => 'MBL-EDI-' . uniqid(),
            'customer_id' => $this->customer->id,
        ]);

        $response = $this->actingAs($this->user)->postJson(route('edi.ocean-export.iftmin.transmit', $shipment->id), [
            'protocol' => 'SFTP',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        Queue::assertPushed(DispatchCarrierEdiJob::class, function ($job) {
            return $job->tries === 3
                && $job->protocol === 'SFTP';
        });

        $this->assertDatabaseHas('edi_transmissions', [
            'company_id' => $this->company->id,
            'message_type' => 'IFTMIN',
            'status' => 'QUEUED',
        ]);

        // Verify queue job execution changes status to DELIVERED
        $transmission = EdiTransmission::where('company_id', $this->company->id)->latest()->first();
        $dispatcher = app(CarrierEdiDispatcher::class);
        $job = new DispatchCarrierEdiJob($transmission->id, 'SFTP');
        $job->handle($dispatcher);

        $transmission->refresh();
        $this->assertEquals('DELIVERED', $transmission->status);
        $this->assertNotNull($transmission->dispatched_at);
        $this->assertNotNull($transmission->acknowledged_at);
    }

    /**
     * Task 6.3 Verification:
     * Harden DomPDF & Implement Streaming for Large Financial Reports.
     * General Ledger and Freight Statement reports export with HTTP 200 without PHP memory exhaustion.
     */
    public function test_large_financial_report_export_memory_hardening_and_streaming()
    {
        // 1. General Ledger Export
        $responseGL = $this->actingAs($this->user)->get(route('accounting.report.general-ledger.export-excel', [
            'period_from' => '2026-01-01',
            'period_to' => '2026-12-31',
        ]));

        $responseGL->assertStatus(200);
        $this->assertTrue(str_contains($responseGL->headers->get('Content-Type'), 'text/csv'));

        // 2. Freight Statement Export
        $responseFS = $this->actingAs($this->user)->get(route('accounting.report.freight-statement.export-excel', [
            'as_of_date' => '2026-12-31',
        ]));

        $responseFS->assertStatus(200);
        $this->assertTrue(str_contains($responseFS->headers->get('Content-Type'), 'text/csv'));
    }
}
