<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyAiCreditTransaction;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaddlePaymentService
{
    protected FrexoAiCreditService $creditService;

    public function __construct(FrexoAiCreditService $creditService)
    {
        $this->creditService = $creditService;
    }

    /**
     * Check if real Paddle Billing API key is configured.
     */
    public function isConfigured(): bool
    {
        $apiKey = config('services.paddle.api_key');
        return !empty($apiKey) && is_string($apiKey) && strlen(trim($apiKey)) > 5;
    }

    public function getClientToken(): ?string
    {
        return config('services.paddle.client_token');
    }

    public function getApiKey(): ?string
    {
        return config('services.paddle.api_key');
    }

    public function getEnvironment(): string
    {
        return strtolower((string) config('services.paddle.env', 'sandbox')) === 'production'
            ? 'production'
            : 'sandbox';
    }

    public function getBaseUrl(): string
    {
        return $this->getEnvironment() === 'production'
            ? 'https://api.paddle.com'
            : 'https://sandbox-api.paddle.com';
    }

    /**
     * Create a Paddle Billing Transaction for AI credit recharge.
     */
    public function createCheckoutTransaction(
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
                'message' => 'Paddle is not configured. Please set PADDLE_API_KEY and PADDLE_CLIENT_TOKEN in your .env file.',
            ];
        }

        try {
            $amountCents = (int) round($amountUsd * 100);
            if ($amountCents < 100) {
                return [
                    'success' => false,
                    'message' => 'Minimum Paddle charge is $1.00 USD.',
                ];
            }

            $response = Http::withToken($this->getApiKey())
                ->acceptJson()
                ->timeout(15)
                ->post($this->getBaseUrl() . '/transactions', [
                    'items' => [[
                        'quantity' => 1,
                        'price' => [
                            'description' => "Frexo AI Credits - {$packageName}",
                            'unit_price' => [
                                'amount' => (string) $amountCents,
                                'currency_code' => 'USD',
                            ],
                            'product' => [
                                'name' => "Frexo AI Credits - {$packageName}",
                                'description' => 'Top-up of ' . number_format($credits) . " AI extraction credits for {$company->name}",
                                'tax_category' => 'saas',
                            ],
                        ],
                    ]],
                    'custom_data' => [
                        'company_id'   => (string) $company->id,
                        'user_id'      => (string) $user->id,
                        'package_id'   => (string) $packageId,
                        'credits'      => (string) $credits,
                        'amount_usd'   => (string) $amountUsd,
                        'package_name' => (string) $packageName,
                    ],
                    'checkout' => [
                        'url' => route('settings.ai-credits.callback'),
                    ],
                ]);

            if (!$response->successful()) {
                $err = $response->json('error.detail') ?? $response->body();
                throw new Exception("Paddle API ({$response->status()}): {$err}");
            }

            $data = $response->json('data');
            $txId = $data['id'] ?? null;
            $checkoutUrl = $data['checkout']['url'] ?? null;

            if (!$txId || !$checkoutUrl) {
                throw new Exception('Paddle did not return a checkout URL.');
            }

            return [
                'success'        => true,
                'transaction_id' => $txId,
                'url'            => $checkoutUrl,
            ];
        } catch (Exception $e) {
            Log::error('Paddle Checkout Creation Error: ' . $e->getMessage(), [
                'company_id' => $company->id,
                'package_id' => $packageId,
                'amount_usd' => $amountUsd,
            ]);

            return [
                'success' => false,
                'message' => 'Paddle Error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Retrieve and verify a Paddle Transaction, then fulfill credits idempotently.
     */
    public function verifyAndFulfillTransaction(string $transactionId): array
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Paddle is not configured in environment.',
            ];
        }

        // Idempotency check
        $existingTx = CompanyAiCreditTransaction::where('reference_doc', $transactionId)
            ->orWhere('metadata->paddle_transaction_id', $transactionId)
            ->first();

        if ($existingTx) {
            return [
                'success'           => true,
                'already_fulfilled' => true,
                'transaction'       => $existingTx,
                'credits'           => (float) $existingTx->credits_amount,
                'balance_after'     => (float) $existingTx->balance_after,
                'message'           => 'Credits for this payment have already been credited.',
            ];
        }

        try {
            $response = Http::withToken($this->getApiKey())
                ->acceptJson()
                ->timeout(15)
                ->get($this->getBaseUrl() . "/transactions/{$transactionId}");

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => 'Transaction not found on Paddle.',
                ];
            }

            $txData = $response->json('data');
            $status = strtolower((string) ($txData['status'] ?? ''));

            if (!in_array($status, ['completed', 'paid'], true)) {
                return [
                    'success' => false,
                    'message' => "Payment is not completed. Current status: {$status}",
                ];
            }

            $customData = $txData['custom_data'] ?? [];
            $companyId = $customData['company_id'] ?? null;
            if (!$companyId) {
                return [
                    'success' => false,
                    'message' => 'No company attached to this payment transaction.',
                ];
            }

            $company = Company::find($companyId);
            if (!$company) {
                return [
                    'success' => false,
                    'message' => "Company ID {$companyId} not found.",
                ];
            }

            $creditsToRecharge = (float) ($customData['credits'] ?? 0);
            $userId = !empty($customData['user_id']) ? (int) $customData['user_id'] : null;
            $totalMinor = $txData['details']['totals']['total'] ?? null;
            $amountPaid = $totalMinor !== null ? ((float) $totalMinor / 100) : (float) ($customData['amount_usd'] ?? 0);
            $currency = strtoupper($txData['currency_code'] ?? 'USD');
            $packageName = $customData['package_name'] ?? 'Custom Top-Up';

            $description = "Paddle Payment Verified ({$packageName}) - \${$amountPaid} {$currency}";

            $tx = $this->creditService->rechargeCredits(
                $company,
                $creditsToRecharge,
                $userId,
                $description,
                'RECHARGE',
                [
                    'gateway'               => 'paddle',
                    'paddle_transaction_id' => $transactionId,
                    'customer_id'           => $txData['customer_id'] ?? null,
                    'amount_paid'           => $amountPaid,
                    'currency'              => $currency,
                    'package_id'            => $customData['package_id'] ?? null,
                    'status'                => 'succeeded',
                ]
            );

            $tx->update(['reference_doc' => $transactionId]);

            Log::info("Paddle Payment Fulfilled for Company {$company->id}: Added {$creditsToRecharge} credits via {$transactionId}");

            return [
                'success'           => true,
                'already_fulfilled' => false,
                'transaction'       => $tx,
                'credits'           => $creditsToRecharge,
                'balance_after'     => (float) $tx->balance_after,
                'message'           => 'Payment successful! Added ' . number_format($creditsToRecharge) . ' credits to your balance.',
            ];
        } catch (Exception $e) {
            Log::error('Paddle Fulfillment Error: ' . $e->getMessage(), ['transaction_id' => $transactionId]);
            return [
                'success' => false,
                'message' => 'Error fulfilling Paddle payment: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Verify Paddle-Signature header (ts=...;h1=...) and process webhook event.
     */
    public function handleWebhook(string $payload, ?string $sigHeader): array
    {
        $webhookSecret = config('services.paddle.webhook_secret');

        try {
            if (!empty($webhookSecret)) {
                if (empty($sigHeader) || !$this->verifySignature($payload, $sigHeader, $webhookSecret)) {
                    throw new Exception('Invalid Paddle webhook signature.');
                }
            }

            $data = json_decode($payload, true);
            if (!$data || !isset($data['event_type'])) {
                throw new Exception('Invalid Paddle webhook payload structure.');
            }

            $eventType = $data['event_type'];
            Log::info("Received Paddle Webhook: {$eventType}");

            if (in_array($eventType, ['transaction.completed', 'transaction.paid'], true)) {
                $txId = $data['data']['id'] ?? null;
                if (!$txId) {
                    throw new Exception('Missing transaction ID in Paddle webhook.');
                }

                $fulfillment = $this->verifyAndFulfillTransaction($txId);
                return [
                    'status'  => 200,
                    'message' => 'Transaction handled',
                    'detail'  => $fulfillment,
                ];
            }

            return [
                'status'  => 200,
                'message' => "Event {$eventType} acknowledged.",
            ];
        } catch (Exception $e) {
            Log::error('Paddle Webhook Verification Error: ' . $e->getMessage());
            return [
                'status'  => 400,
                'message' => 'Webhook error: ' . $e->getMessage(),
            ];
        }
    }

    protected function verifySignature(string $payload, string $sigHeader, string $secret): bool
    {
        $parts = [];
        foreach (explode(';', $sigHeader) as $segment) {
            $kv = explode('=', trim($segment), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }

        if (empty($parts['ts']) || empty($parts['h1'])) {
            return false;
        }

        $signedPayload = $parts['ts'] . ':' . $payload;
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        return hash_equals($expected, $parts['h1']);
    }
}
