<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyAiCreditTransaction;
use App\Models\User;
use App\Services\PaddlePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaddleCheckoutAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_paddle_service_reports_configured_only_when_api_key_present(): void
    {
        config(['services.paddle.api_key' => null]);
        $service = app(PaddlePaymentService::class);
        $this->assertFalse($service->isConfigured());

        config(['services.paddle.api_key' => 'pdl_sdbx_apikey_1234567890']);
        $this->assertTrue($service->isConfigured());
    }

    public function test_paddle_checkout_creates_transaction_and_fulfills_idempotently(): void
    {
        config([
            'services.paddle.env'     => 'sandbox',
            'services.paddle.api_key' => 'pdl_sdbx_apikey_test_123456',
        ]);

        $company = Company::create([
            'name' => 'Paddle Test Logistics',
            'code' => 'PTL-' . random_int(100, 999),
            'frexo_ai_credits' => 100,
        ]);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);

        Http::fake([
            'https://sandbox-api.paddle.com/transactions' => Http::response([
                'data' => [
                    'id' => 'txn_test_01abc',
                    'checkout' => ['url' => 'https://sandbox-checkout.paddle.com/txn_test_01abc'],
                ],
            ], 201),
            'https://sandbox-api.paddle.com/transactions/txn_test_01abc' => Http::response([
                'data' => [
                    'id' => 'txn_test_01abc',
                    'status' => 'completed',
                    'currency_code' => 'USD',
                    'customer_id' => 'ctm_test_1',
                    'details' => ['totals' => ['total' => '4500']],
                    'custom_data' => [
                        'company_id'   => (string) $company->id,
                        'user_id'      => (string) $user->id,
                        'package_id'   => 'growth',
                        'package_name' => 'Growth Pack',
                        'credits'      => '5000',
                        'amount_usd'   => '45',
                    ],
                ],
            ], 200),
        ]);

        $service = app(PaddlePaymentService::class);
        $checkout = $service->createCheckoutTransaction($company, $user, 'growth', 'Growth Pack', 5000, 45.00);

        $this->assertTrue($checkout['success']);
        $this->assertSame('txn_test_01abc', $checkout['transaction_id']);

        $initialBalance = (float) $company->fresh()->frexo_ai_credits;
        $first = $service->verifyAndFulfillTransaction('txn_test_01abc');
        $this->assertTrue($first['success']);
        $this->assertFalse($first['already_fulfilled']);
        $this->assertEquals($initialBalance + 5000.0, (float) $company->fresh()->frexo_ai_credits);

        // Second call must be idempotent
        $second = $service->verifyAndFulfillTransaction('txn_test_01abc');
        $this->assertTrue($second['success']);
        $this->assertTrue($second['already_fulfilled']);
        $this->assertEquals($initialBalance + 5000.0, (float) $company->fresh()->frexo_ai_credits);
    }

    public function test_paddle_webhook_verifies_hmac_signature_and_rejects_invalid(): void
    {
        config([
            'services.paddle.env'            => 'sandbox',
            'services.paddle.api_key'        => 'pdl_sdbx_apikey_test_123456',
            'services.paddle.webhook_secret' => 'pdl_ntfset_secret_abc',
        ]);

        $company = Company::create([
            'name' => 'Webhook Test Co',
            'code' => 'WTC-' . random_int(100, 999),
            'frexo_ai_credits' => 0,
        ]);

        $payload = json_encode([
            'event_type' => 'transaction.completed',
            'data'       => ['id' => 'txn_wh_999'],
        ]);

        // Invalid signature -> 400
        $badRes = $this->postJson('/api/webhooks/paddle', json_decode($payload, true), [
            'Paddle-Signature' => 'ts=1700000000;h1=invalidsig',
        ]);
        $badRes->assertStatus(400);

        // Valid signature -> 200 and credits added
        Http::fake([
            'https://sandbox-api.paddle.com/transactions/txn_wh_999' => Http::response([
                'data' => [
                    'id' => 'txn_wh_999',
                    'status' => 'completed',
                    'currency_code' => 'USD',
                    'details' => ['totals' => ['total' => '1000']],
                    'custom_data' => [
                        'company_id'   => (string) $company->id,
                        'package_id'   => 'starter',
                        'package_name' => 'Starter Pack',
                        'credits'      => '1000',
                        'amount_usd'   => '10',
                    ],
                ],
            ], 200),
        ]);

        $ts = time();
        $sig = hash_hmac('sha256', "{$ts}:{$payload}", 'pdl_ntfset_secret_abc');
        $initialBalance = (float) $company->fresh()->frexo_ai_credits;

        $goodRes = $this->call(
            'POST',
            '/api/webhooks/paddle',
            [],
            [],
            [],
            [
                'CONTENT_TYPE'          => 'application/json',
                'HTTP_PADDLE_SIGNATURE' => "ts={$ts};h1={$sig}",
            ],
            $payload
        );

        $goodRes->assertStatus(200);
        $this->assertEquals($initialBalance + 1000.0, (float) $company->fresh()->frexo_ai_credits);
        $this->assertDatabaseHas('company_ai_credit_transactions', [
            'company_id'    => $company->id,
            'reference_doc' => 'txn_wh_999',
        ]);
    }
}
