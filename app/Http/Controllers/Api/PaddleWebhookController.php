<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaddlePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaddleWebhookController extends Controller
{
    public function handleWebhook(Request $request, PaddlePaymentService $paddleService): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Paddle-Signature');

        Log::info('Paddle Webhook ping received', [
            'has_signature' => !empty($sigHeader),
            'length'        => strlen($payload),
        ]);

        $result = $paddleService->handleWebhook($payload, $sigHeader);

        return response()->json([
            'status'  => $result['status'] === 200 ? 'ok' : 'error',
            'message' => $result['message'],
        ], $result['status']);
    }
}
