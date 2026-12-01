<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StripePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StripeWebhookController extends Controller
{
    /**
     * Handle incoming Stripe webhook notifications.
     */
    public function handleWebhook(Request $request, StripePaymentService $stripeService): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        Log::info('Stripe Webhook ping received', [
            'has_sig' => !empty($sigHeader),
            'length' => strlen($payload),
        ]);

        $result = $stripeService->handleWebhook($payload, $sigHeader);

        return response()->json($result, $result['status'] ?? 200);
    }
}
