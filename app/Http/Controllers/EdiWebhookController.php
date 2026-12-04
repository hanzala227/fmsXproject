<?php

namespace App\Http\Controllers;

use App\Models\EdiConnection;
use App\Models\EdiTransmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class EdiWebhookController extends Controller
{
    /**
     * Receive inbound EDI acknowledgments (CONTRL, APERAK, FMA, FNA, status updates)
     * from a paid EDI API Aggregator (INTTRA, CargoSmart, Descartes, Orderful, etc.).
     */
    public function handle(string $provider, Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-EDI-Signature')
            ?? $request->header('X-Signature')
            ?? $request->header('X-Hub-Signature-256');

        $payload = $request->all();
        $extId = $payload['transaction_id'] ?? $payload['external_transaction_id'] ?? $payload['message_id'] ?? null;
        $controlRef = $payload['control_reference'] ?? $payload['reference'] ?? null;

        if (empty($extId) && empty($controlRef)) {
            return response()->json([
                'success' => false,
                'message' => 'Missing transaction_id or control_reference.',
            ], 422);
        }

        $transmission = EdiTransmission::withoutGlobalScopes()
            ->when($extId, fn ($q) => $q->where('external_transaction_id', $extId))
            ->when(!$extId && $controlRef, fn ($q) => $q->where('control_reference', $controlRef))
            ->latest('id')
            ->first();

        if (!$transmission) {
            return response()->json([
                'success' => false,
                'message' => 'Matching EDI transmission not found.',
            ], 404);
        }

        // Verify HMAC-SHA256 signature if the tenant's connection has a webhook_secret
        $connection = $transmission->connection
            ?: EdiConnection::withoutGlobalScopes()
                ->where('company_id', $transmission->company_id)
                ->where('provider', $provider)
                ->where('is_active', true)
                ->latest('id')
                ->first();

        if ($connection && !empty($connection->webhook_secret)) {
            if (empty($signature)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Missing webhook signature.',
                ], 401);
            }

            $expected = hash_hmac('sha256', $rawBody, (string) $connection->webhook_secret);
            $provided = str_starts_with((string) $signature, 'sha256=')
                ? substr((string) $signature, 7)
                : (string) $signature;

            if (!hash_equals($expected, $provided)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid webhook signature.',
                ], 401);
            }
        }

        $incomingStatus = strtoupper((string) ($payload['status'] ?? 'ACKNOWLEDGED'));
        $mappedStatus = match ($incomingStatus) {
            'ACCEPTED', 'ACKNOWLEDGED', 'ACK', 'CONTRL_OK', 'FMA' => 'ACKNOWLEDGED',
            'DELIVERED', 'SENT'                                   => 'DELIVERED',
            'REJECTED', 'FAILED', 'ERROR', 'FNA', 'NACK'          => 'FAILED',
            default                                               => 'ACKNOWLEDGED',
        };

        $update = [
            'status'      => $mappedStatus,
            'ack_code'    => $payload['ack_code'] ?? $transmission->ack_code,
            'ack_payload' => mb_substr($rawBody ?: json_encode($payload), 0, 4000),
        ];

        if (in_array($mappedStatus, ['ACKNOWLEDGED', 'DELIVERED'], true)) {
            $update['acknowledged_at'] = Carbon::now();
            $update['error_message'] = null;
        } else {
            $update['error_message'] = $payload['error_message'] ?? $payload['reason'] ?? 'Rejected by carrier/aggregator.';
        }

        $transmission->update($update);

        return response()->json([
            'success'         => true,
            'transmission_id' => $transmission->id,
            'status'          => $transmission->status,
        ]);
    }
}
