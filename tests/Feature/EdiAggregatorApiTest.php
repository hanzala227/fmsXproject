<?php

namespace Tests\Feature;

use App\Jobs\DispatchCarrierEdiJob;
use App\Models\Company;
use App\Models\EdiConnection;
use App\Models\EdiTransmission;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Models\Port;
use App\Models\TradePartner;
use App\Models\User;
use App\Models\Vessel;
use App\Services\Edi\Transmission\CarrierEdiDispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EdiAggregatorApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'freightX_audit',
        ]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_tenant_can_save_encrypted_api_aggregator_connection(): void
    {
        $company = Company::create(['name' => 'EDI Conn Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $response = $this->actingAs($user)->postJson(route('edi.connections.save'), [
            'provider'       => 'inttra',
            'endpoint_url'   => 'https://api.inttra.example.com/v1/edi',
            'auth_type'      => 'bearer',
            'sender_id'      => 'FREIGHTX01',
            'api_key'        => 'secret-bearer-token-123',
            'webhook_secret' => 'whsec_test_999',
            'sandbox_mode'   => false,
            'is_active'      => true,
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertArrayNotHasKey('api_key', $response->json('connection'));
        $this->assertArrayNotHasKey('webhook_secret', $response->json('connection'));

        $conn = EdiConnection::where('company_id', $company->id)->first();
        $this->assertNotNull($conn);
        $this->assertEquals('inttra', $conn->provider);
        $this->assertEquals('secret-bearer-token-123', $conn->api_key);
        $this->assertEquals('whsec_test_999', $conn->webhook_secret);
        $this->assertFalse($conn->sandbox_mode);
    }

    public function test_live_connection_enforces_strict_validation_and_transmits_via_http(): void
    {
        Storage::fake('local');
        Queue::fake();

        $company = Company::create(['name' => 'EDI Live Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        EdiConnection::create([
            'company_id'     => $company->id,
            'provider'       => 'inttra',
            'endpoint_url'   => 'https://api.inttra.example.com/v1/edi',
            'auth_type'      => 'bearer',
            'api_key'        => 'live-token-abc',
            'webhook_secret' => 'whsec_live_123',
            'sender_id'      => 'FREIGHTX01',
            'sandbox_mode'   => false,
            'is_active'      => true,
        ]);

        // 1. Incomplete shipment must be rejected with 422 in live mode
        $incomplete = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OEX-INC-' . uniqid(),
            'status'     => 'Draft',
        ]);

        $failRes = $this->actingAs($user)->postJson(route('edi.ocean-export.iftmin.transmit', $incomplete->id));
        $failRes->assertStatus(422)->assertJson(['success' => false]);

        // 2. Complete shipment queues & dispatches via Http::fake
        $shipper = TradePartner::create(['company_id' => $company->id, 'code' => 'SHP1', 'name' => 'Shipper LLC', 'type' => 'SHIPPER']);
        $consignee = TradePartner::create(['company_id' => $company->id, 'code' => 'CNE1', 'name' => 'Consignee GmbH', 'type' => 'CONSIGNEE']);
        $carrier = TradePartner::create(['company_id' => $company->id, 'code' => 'MAEU', 'name' => 'Maersk', 'type' => 'CARRIER']);
        $pol = Port::first();
        $pod = Port::latest()->first();
        $vessel = Vessel::first() ?? Vessel::create(['name' => 'MAERSK TEST', 'code' => 'MTEST']);

        $complete = OceanExport::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'file_no'         => 'OEX-LIVE-' . uniqid(),
            'booking_no'      => 'BKG-LIVE-1001',
            'dm_shipper_id'   => $shipper->id,
            'dm_consignee_id' => $consignee->id,
            'carrier_id'      => $carrier->id,
            'vessel_id'       => $vessel->id,
            'pol_id'          => $pol?->id,
            'pod_id'          => $pod?->id,
            'status'          => 'Confirmed',
        ]);
        OceanExportContainer::withoutGlobalScopes()->create([
            'company_id'      => $company->id,
            'ocean_export_id' => $complete->id,
            'container_no'    => 'MSKU1234567',
            'weight_kg'       => 18500,
        ]);

        $res = $this->actingAs($user)->postJson(route('edi.ocean-export.iftmin.transmit', $complete->id), [
            'protocol' => 'API',
        ]);
        $res->assertStatus(200)->assertJson(['success' => true]);
        $txId = $res->json('transmission.id');

        Http::fake([
            'api.inttra.example.com/*' => Http::response([
                'transaction_id' => 'INTTRA-TX-98765',
                'status'         => 'TRANSMITTED',
            ], 202),
        ]);

        (new DispatchCarrierEdiJob($txId, 'API'))->handle(app(CarrierEdiDispatcher::class));

        $tx = EdiTransmission::withoutGlobalScopes()->find($txId);
        $this->assertEquals('TRANSMITTED', $tx->status);
        $this->assertEquals('INTTRA-TX-98765', $tx->external_transaction_id);
        $this->assertEquals(202, $tx->http_status);
        $this->assertEquals(1, $tx->attempts);

        // 3. Inbound HMAC-SHA256 webhook updates status to ACKNOWLEDGED
        $webhookBody = json_encode([
            'transaction_id' => 'INTTRA-TX-98765',
            'status'         => 'ACKNOWLEDGED',
            'ack_code'       => 'CONTRL',
        ]);
        $badSigRes = $this->postJson('/api/webhooks/edi/inttra', json_decode($webhookBody, true), [
            'X-EDI-Signature' => 'invalid-sig',
        ]);
        $badSigRes->assertStatus(401);

        $validSig = hash_hmac('sha256', $webhookBody, 'whsec_live_123');
        $goodSigRes = $this->call(
            'POST',
            '/api/webhooks/edi/inttra',
            [],
            [],
            [],
            [
                'CONTENT_TYPE'         => 'application/json',
                'HTTP_X_EDI_SIGNATURE' => 'sha256=' . $validSig,
            ],
            $webhookBody
        );
        $goodSigRes->assertStatus(200)->assertJson([
            'success' => true,
            'status'  => 'ACKNOWLEDGED',
        ]);

        $tx->refresh();
        $this->assertEquals('ACKNOWLEDGED', $tx->status);
        $this->assertNotNull($tx->acknowledged_at);
    }

    public function test_failed_http_marks_failed_and_tenant_can_retry_while_cross_tenant_blocked(): void
    {
        Storage::fake('local');
        Queue::fake();

        $companyA = Company::create(['name' => 'Tenant A ' . uniqid(), 'status' => 'active']);
        $userA = User::factory()->create(['company_id' => $companyA->id]);

        $companyB = Company::create(['name' => 'Tenant B ' . uniqid(), 'status' => 'active']);
        $userB = User::factory()->create(['company_id' => $companyB->id]);

        EdiConnection::create([
            'company_id'   => $companyA->id,
            'provider'     => 'orderful',
            'endpoint_url' => 'https://api.orderful.example.com/v1/edi',
            'auth_type'    => 'api_key_header',
            'api_key'      => 'key-123',
            'sandbox_mode' => false,
            'is_active'    => true,
        ]);

        $tx = EdiTransmission::withoutGlobalScopes()->create([
            'company_id'        => $companyA->id,
            'message_type'      => 'IFTMIN',
            'control_reference' => 'IF-FAIL-1',
            'file_name'         => 'IFTMIN_FAIL.edi',
            'carrier_scac'      => 'MAEU',
            'protocol'          => 'API',
            'status'            => 'QUEUED',
            'payload_preview'   => 'UNB+...',
        ]);

        Http::fake([
            'api.orderful.example.com/*' => Http::response(['error' => 'Gateway Timeout'], 502),
        ]);

        try {
            (new DispatchCarrierEdiJob($tx->id, 'API'))->handle(app(CarrierEdiDispatcher::class));
            $this->fail('Expected RuntimeException on HTTP 502');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('502', $e->getMessage());
        }

        $tx->refresh();
        $this->assertEquals('FAILED', $tx->status);
        $this->assertStringContainsString('502', $tx->error_message);

        // Tenant B cannot retry Tenant A's transmission
        $this->actingAs($userB)->postJson(route('edi.transmissions.retry', $tx->id))->assertStatus(404);

        // Tenant A can retry
        $this->actingAs($userA)->postJson(route('edi.transmissions.retry', $tx->id))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $tx->refresh();
        $this->assertEquals('QUEUED', $tx->status);
        $this->assertNull($tx->error_message);
    }

    public function test_air_control_ref_is_unique_unb_qualifiers_apply_and_non_admin_blocked_from_connections(): void
    {
        Storage::fake('local');
        Queue::fake();

        $company = Company::create(['name' => 'Strict EDI Co ' . uniqid(), 'status' => 'active']);
        $operator = User::factory()->create(['company_id' => $company->id, 'role' => 'Operator']);

        // 1. Non-Admin/Manager blocked from modifying EDI connection settings
        $this->actingAs($operator)->postJson(route('edi.connections.save'), [
            'provider'  => 'inttra',
            'auth_type' => 'bearer',
        ])->assertStatus(403);

        // 2. UNB qualifiers from connection apply cleanly
        $shipment = OceanExport::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'file_no'    => 'OE-QUAL-' . uniqid(),
            'booking_no' => 'BK-QUAL-1',
        ]);
        $compiled = \App\Services\Edi\Ocean\IftminGenerator::forShipment($shipment, 'MYFMS01', 'INTTRA', '01', '14')
            ->generate()
            ->compile(false);
        $this->assertStringContainsString('UNB+UNOA:2+MYFMS01:01+INTTRA:14+', $compiled);

        // 3. Air FWB dispatches produce unique control_reference values
        $dispatcher = app(CarrierEdiDispatcher::class);
        $fwbPayload = "FWB/16\r\n176-12345675LHRJFK/T10K100.0MC0.50\r\n";
        $tx1 = $dispatcher->dispatch('FWB', $fwbPayload, 'FWB_1.txt', 'EK', null, 'API', $company->id, $operator->id, true);
        $tx2 = $dispatcher->dispatch('FWB', $fwbPayload, 'FWB_2.txt', 'EK', null, 'API', $company->id, $operator->id, true);

        $this->assertNotEquals('FWB/16', $tx1->control_reference);
        $this->assertNotEquals($tx1->control_reference, $tx2->control_reference);
    }
}
