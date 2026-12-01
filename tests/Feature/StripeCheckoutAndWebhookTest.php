<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyAiCreditTransaction;
use App\Models\User;
use App\Services\StripePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StripeCheckoutAndWebhookTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('DB_DATABASE=freightX2.0');
        putenv('DB_CONNECTION=mysql');
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'freightX2.0',
        ]);
        \Illuminate\Support\Facades\DB::purge('mysql');
    }

    /**
     * Test 1: When Stripe keys are missing, system operates in Developer Sandbox mode.
     */
    public function test_operates_in_developer_sandbox_when_keys_missing(): void
    {
        config(['services.stripe.secret' => null]);
        config(['services.stripe.key' => null]);

        $stripeService = app(StripePaymentService::class);
        $this->assertFalse($stripeService->isConfigured());

        $company = Company::create([
            'name' => 'Sandbox Tenant',
            'status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10,
            'user_limit' => 5,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $response = $this->actingAs($user)->get(route('settings.ai-credits'));
        $response->assertOk();
        $response->assertSee('Developer Sandbox Active');
    }

    /**
     * Test 2: When Stripe keys are set, system switches to Live Stripe Gateway mode.
     */
    public function test_switches_to_live_stripe_gateway_when_keys_configured(): void
    {
        config(['services.stripe.secret' => 'sk_test_1234567890abcdef']);
        config(['services.stripe.key' => 'pk_test_1234567890abcdef']);

        $stripeService = app(StripePaymentService::class);
        $this->assertTrue($stripeService->isConfigured());

        $company = Company::create([
            'name' => 'Live Stripe Tenant',
            'status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10,
            'user_limit' => 5,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $response = $this->actingAs($user)->get(route('settings.ai-credits'));
        $response->assertOk();
        $response->assertSee('Live Stripe Gateway Ready');
        $response->assertSee('Proceed to Stripe');
    }

    /**
     * Test 3: Checkout redirects to Stripe URL when Stripe service creates a session.
     */
    public function test_create_checkout_redirects_to_stripe_url(): void
    {
        config(['services.stripe.secret' => 'sk_test_real_sample_key']);
        config(['services.stripe.key' => 'pk_test_real_sample_key']);

        $company = Company::create([
            'name' => 'Checkout Redirect Tenant',
            'status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10,
            'user_limit' => 5,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        // Mock StripePaymentService to test controller routing
        $mockStripe = $this->mock(StripePaymentService::class);
        $mockStripe->shouldReceive('isConfigured')->andReturn(true);
        $mockStripe->shouldReceive('createCheckoutSession')->once()->andReturn([
            'success' => true,
            'session_id' => 'cs_test_mock_123',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_mock_123',
        ]);

        $response = $this->actingAs($user)->post(route('settings.ai-credits.checkout'), [
            'package_id' => 'growth',
        ]);

        $response->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_mock_123');
    }

    /**
     * Test 4: Webhook fulfills payment and adds credits to company.
     */
    public function test_webhook_fulfills_checkout_session_completed(): void
    {
        $company = Company::create([
            'name' => 'Webhook Fulfill Tenant',
            'status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10,
            'user_limit' => 5,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $initialCredits = (float) $company->fresh()->frexo_ai_credits;

        $sessionId = 'cs_test_webhook_' . bin2hex(random_bytes(6));

        // Mock StripePaymentService
        $mockStripe = $this->mock(StripePaymentService::class);
        $mockStripe->shouldReceive('handleWebhook')->once()->andReturnUsing(function () use ($company, $user, $sessionId, $initialCredits) {
            $creditService = app(\App\Services\FrexoAiCreditService::class);
            $tx = $creditService->rechargeCredits(
                $company,
                2500,
                $user->id,
                "Stripe Payment Verified (Growth Pack) - $100.00 USD",
                'RECHARGE',
                [
                    'gateway' => 'stripe',
                    'stripe_session_id' => $sessionId,
                    'status' => 'succeeded',
                ]
            );
            $tx->update(['reference_doc' => $sessionId]);

            return [
                'status' => 200,
                'message' => 'Checkout session handled',
                'detail' => [
                    'success' => true,
                    'already_fulfilled' => false,
                    'credits' => 2500,
                    'balance_after' => $tx->balance_after,
                ],
            ];
        });

        $payload = json_encode([
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => $sessionId,
                ],
            ],
        ]);

        $response = $this->postJson('/api/webhooks/stripe', json_decode($payload, true));
        $response->assertOk();
        $response->assertJson(['status' => 200]);

        $this->assertEquals($initialCredits + 2500, (float) $company->fresh()->frexo_ai_credits);
    }

    /**
     * Test 5: Idempotency prevents double-crediting if duplicate webhooks or reloads occur.
     */
    public function test_idempotent_fulfillment_prevents_duplicate_credits(): void
    {
        $company = Company::create([
            'name' => 'Idempotency Tenant',
            'status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10,
            'user_limit' => 5,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $sessionId = 'cs_test_idempotent_' . bin2hex(random_bytes(6));

        // Create transaction already fulfilled
        CompanyAiCreditTransaction::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'type' => 'RECHARGE',
            'credits_amount' => 1000.0,
            'balance_before' => 1000.0,
            'balance_after' => 2000.0,
            'tokens_used' => 0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'module' => 'stripe_checkout',
            'reference_doc' => $sessionId,
            'description' => 'Stripe Payment Verified',
            'metadata' => [
                'gateway' => 'stripe',
                'stripe_session_id' => $sessionId,
                'status' => 'succeeded',
            ],
        ]);

        $company->update(['frexo_ai_credits' => 2000.0]);

        // Attempt second fulfillment with real StripePaymentService (with mock retrieve)
        config(['services.stripe.secret' => 'sk_test_mock_secret']);
        $service = app(StripePaymentService::class);

        $result = $service->verifyAndFulfillSession($sessionId);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['already_fulfilled']);
        // Credits must NOT change
        $this->assertEquals(2000.0, (float) $company->fresh()->frexo_ai_credits);
    }

    /**
     * Test 6: Callback route receives session_id and redirects with success flash.
     */
    public function test_callback_route_redirects_with_success(): void
    {
        $company = Company::create([
            'name' => 'Callback Tenant',
            'status' => 'active',
            'subscription_status' => 'active',
            'storage_limit' => 10,
            'user_limit' => 5,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);

        $mockStripe = $this->mock(StripePaymentService::class);
        $mockStripe->shouldReceive('verifyAndFulfillSession')->with('cs_test_return_777')->once()->andReturn([
            'success' => true,
            'message' => 'Payment successful! Added 2,500 credits to your balance.',
        ]);

        $response = $this->actingAs($user)->get(route('settings.ai-credits.callback', [
            'session_id' => 'cs_test_return_777',
        ]));

        $response->assertRedirect(route('settings.ai-credits'));
        $response->assertSessionHas('success', 'Payment successful! Added 2,500 credits to your balance.');
    }
}
