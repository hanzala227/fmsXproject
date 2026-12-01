<?php

namespace Tests\Feature;

use Tests\TestCase;

class ShipmentBeatWebhookSecurityTest extends TestCase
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
    public function test_webhook_rejected_when_secret_set_and_signature_missing()
    {
        config(['services.shipmentbeat.webhook_secret' => 'test_webhook_secret_key_123']);

        $response = $this->postJson('/api/webhooks/shipmentbeat', [
            'type' => 'tracking.update',
            'data' => ['trackingNumber' => 'MSKU1234567'],
        ]);

        $response->assertStatus(401);
        $response->assertJson(['error' => 'Unauthorized: Missing signature header.']);
    }

    public function test_webhook_rejected_when_signature_is_invalid()
    {
        config(['services.shipmentbeat.webhook_secret' => 'test_webhook_secret_key_123']);

        $response = $this->withHeaders([
            'X-ShipmentBeat-Signature' => 'invalid_signature_hex_value',
        ])->postJson('/api/webhooks/shipmentbeat', [
            'type' => 'tracking.update',
            'data' => ['trackingNumber' => 'MSKU1234567'],
        ]);

        $response->assertStatus(401);
        $response->assertJson(['error' => 'Unauthorized: Invalid signature.']);
    }

    public function test_webhook_accepted_when_hmac_signature_is_valid()
    {
        $secret = 'test_webhook_secret_key_123';
        config(['services.shipmentbeat.webhook_secret' => $secret]);

        $payload = json_encode([
            'type' => 'ping',
            'message' => 'health check',
        ]);

        $signature = hash_hmac('sha256', $payload, $secret);

        $response = $this->call(
            'POST',
            '/api/webhooks/shipmentbeat',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SHIPMENTBEAT_SIGNATURE' => $signature,
            ],
            $payload
        );

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_webhook_get_request_returns_healthy_status()
    {
        $response = $this->getJson('/api/webhooks/shipmentbeat');

        $response->assertStatus(200);
        $response->assertJson(['status' => 'healthy']);
    }

    public function test_webhook_replayed_event_is_deduplicated_idempotently()
    {
        $secret = 'test_webhook_secret_key_123';
        config(['services.shipmentbeat.webhook_secret' => $secret]);

        $payload = json_encode([
            'id' => 'evt_unique_test_12345',
            'type' => 'tracking.update',
            'data' => [
                'trackingNumber' => 'MSKU9999999',
                'status' => 'in_transit',
            ],
        ]);

        $signature = hash_hmac('sha256', $payload, $secret);

        // First delivery
        $res1 = $this->call(
            'POST',
            '/api/webhooks/shipmentbeat',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SHIPMENTBEAT_SIGNATURE' => $signature,
            ],
            $payload
        );
        $res1->assertStatus(200);

        // Replay of same payload inside window
        $res2 = $this->call(
            'POST',
            '/api/webhooks/shipmentbeat',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SHIPMENTBEAT_SIGNATURE' => $signature,
            ],
            $payload
        );
        $res2->assertStatus(200);
        $res2->assertJson([
            'success' => true,
            'duplicate' => true,
        ]);
    }
}
