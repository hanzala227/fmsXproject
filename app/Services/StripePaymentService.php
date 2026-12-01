<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyAiCreditTransaction;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;
use Stripe\Webhook as StripeWebhook;

class StripePaymentService
{
    protected FrexoAiCreditService $creditService;

    public function __construct(FrexoAiCreditService $creditService)
    {
        $this->creditService = $creditService;
    }

    /**
     * Check if real Stripe API keys are configured.
     */
    public function isConfigured(): bool
    {
        $secret = config('services.stripe.secret');
        return !empty($secret) && is_string($secret) && strlen(trim($secret)) > 5;
    }

    /**
     * Get Stripe publishable key if available.
     */
    public function getPublishableKey(): ?string
    {
        return config('services.stripe.key');
    }

    /**
     * Get Stripe secret key.
     */
    public function getSecretKey(): ?string
    {
        return config('services.stripe.secret');
    }

    /**
     * Create a Stripe Checkout Session for AI credit recharge.
     *
     * @param Company $company
     * @param User $user
     * @param string $packageId
     * @param string $packageName
     * @param float $credits
     * @param float $amountUsd
     * @return array
     */
    public function createCheckoutSession(
        Company $company,
        User $user,
        string $packageId,
        string $packageName,
        float $credits,
        float $amountUsd
    ): array {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Stripe is not configured. Please set STRIPE_KEY and STRIPE_SECRET in your .env file.',
            ];
        }

        try {
            Stripe::setApiKey($this->getSecretKey());

            $amountCents = (int) round($amountUsd * 100);
            if ($amountCents < 50) {
                return [
                    'success' => false,
                    'message' => 'Minimum Stripe charge is $0.50 USD.',
                ];
            }

            $successUrl = route('settings.ai-credits.callback') . '?session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('settings.ai-credits') . '?canceled=1';

            $session = StripeSession::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $amountCents,
                        'product_data' => [
                            'name' => "Frexo AI Credits - {$packageName}",
                            'description' => "Top-up of " . number_format($credits) . " AI extraction credits for {$company->name}",
                            'images' => [url('/favicon.ico')],
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'customer_email' => $user->email,
                'client_reference_id' => (string) $company->id,
                'metadata' => [
                    'company_id' => (string) $company->id,
                    'user_id' => (string) $user->id,
                    'package_id' => (string) $packageId,
                    'credits' => (string) $credits,
                    'amount_usd' => (string) $amountUsd,
                    'package_name' => (string) $packageName,
                ],
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ]);

            return [
                'success' => true,
                'session_id' => $session->id,
                'url' => $session->url,
            ];
        } catch (Exception $e) {
            Log::error('Stripe Checkout Session Creation Error: ' . $e->getMessage(), [
                'company_id' => $company->id,
                'package_id' => $packageId,
                'amount_usd' => $amountUsd,
            ]);

            return [
                'success' => false,
                'message' => 'Stripe Error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Retrieve and verify a Stripe Checkout Session, then fulfill credits idempotently.
     *
     * @param string $sessionId
     * @return array
     */
    public function verifyAndFulfillSession(string $sessionId): array
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Stripe is not configured in environment.',
            ];
        }

        // Idempotency check: has this session already been fulfilled?
        $existingTx = CompanyAiCreditTransaction::where('reference_doc', $sessionId)
            ->orWhere('metadata->stripe_session_id', $sessionId)
            ->first();

        if ($existingTx) {
            return [
                'success' => true,
                'already_fulfilled' => true,
                'transaction' => $existingTx,
                'credits' => (float) $existingTx->credits_amount,
                'balance_after' => (float) $existingTx->balance_after,
                'message' => 'Credits for this payment have already been credited.',
            ];
        }

        try {
            Stripe::setApiKey($this->getSecretKey());

            $session = StripeSession::retrieve([
                'id' => $sessionId,
                'expand' => ['payment_intent'],
            ]);

            if (!$session) {
                return [
                    'success' => false,
                    'message' => 'Checkout session not found on Stripe.',
                ];
            }

            if ($session->payment_status !== 'paid') {
                return [
                    'success' => false,
                    'message' => "Payment is not completed. Current status: {$session->payment_status}",
                ];
            }

            $companyId = $session->client_reference_id ?? ($session->metadata['company_id'] ?? null);
            if (!$companyId) {
                return [
                    'success' => false,
                    'message' => 'No company attached to this payment session.',
                ];
            }

            $company = Company::find($companyId);
            if (!$company) {
                return [
                    'success' => false,
                    'message' => "Company ID {$companyId} not found.",
                ];
            }

            $creditsToRecharge = (float) ($session->metadata['credits'] ?? 0);
            $userId = !empty($session->metadata['user_id']) ? (int) $session->metadata['user_id'] : null;
            $amountPaid = isset($session->amount_total) ? ($session->amount_total / 100) : (float) ($session->metadata['amount_usd'] ?? 0);
            $currency = strtoupper($session->currency ?? 'USD');
            $packageName = $session->metadata['package_name'] ?? 'Custom Top-Up';

            $paymentIntentId = is_object($session->payment_intent) ? $session->payment_intent->id : ($session->payment_intent ?? null);

            $description = "Stripe Payment Verified ({$packageName}) - \${$amountPaid} {$currency}";

            $tx = $this->creditService->rechargeCredits(
                $company,
                $creditsToRecharge,
                $userId,
                $description,
                'RECHARGE',
                [
                    'gateway' => 'stripe',
                    'stripe_session_id' => $session->id,
                    'payment_intent' => $paymentIntentId,
                    'customer_email' => $session->customer_details->email ?? null,
                    'amount_paid' => $amountPaid,
                    'currency' => $currency,
                    'package_id' => $session->metadata['package_id'] ?? null,
                    'status' => 'succeeded',
                ]
            );

            // Set reference doc to session_id for direct index lookup
            $tx->update(['reference_doc' => $session->id]);

            Log::info("Stripe Payment Fulfilled for Company {$company->id}: Added {$creditsToRecharge} credits via session {$session->id}");

            return [
                'success' => true,
                'already_fulfilled' => false,
                'transaction' => $tx,
                'credits' => $creditsToRecharge,
                'balance_after' => (float) $tx->balance_after,
                'message' => "Payment successful! Added " . number_format($creditsToRecharge) . " credits to your balance.",
            ];
        } catch (Exception $e) {
            Log::error('Stripe Fulfillment Error: ' . $e->getMessage(), ['session_id' => $sessionId]);
            return [
                'success' => false,
                'message' => 'Error fulfilling Stripe payment: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Process an incoming Stripe Webhook.
     *
     * @param string $payload
     * @param string|null $sigHeader
     * @return array
     */
    public function handleWebhook(string $payload, ?string $sigHeader): array
    {
        $webhookSecret = config('services.stripe.webhook');

        try {
            if (!empty($webhookSecret) && !empty($sigHeader)) {
                $event = StripeWebhook::constructEvent($payload, $sigHeader, $webhookSecret);
            } else {
                $data = json_decode($payload, true);
                if (!$data || !isset($data['type'])) {
                    throw new Exception('Invalid webhook payload structure.');
                }
                $event = (object) $data;
            }

            $eventType = is_object($event) ? ($event->type ?? null) : ($event['type'] ?? null);

            Log::info("Received Stripe Webhook: {$eventType}");

            if ($eventType === 'checkout.session.completed') {
                $sessionData = is_object($event) ? $event->data->object : $event['data']['object'];
                $sessionId = is_object($sessionData) ? $sessionData->id : $sessionData['id'];

                $fulfillment = $this->verifyAndFulfillSession($sessionId);
                return [
                    'status' => 200,
                    'message' => 'Checkout session handled',
                    'detail' => $fulfillment,
                ];
            }

            return [
                'status' => 200,
                'message' => "Event {$eventType} acknowledged.",
            ];
        } catch (Exception $e) {
            Log::error('Stripe Webhook Verification Error: ' . $e->getMessage());
            return [
                'status' => 400,
                'message' => 'Webhook error: ' . $e->getMessage(),
            ];
        }
    }
}
