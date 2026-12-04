<?php

namespace App\Services\Edi\Transmission;

use App\Models\EdiConnection;
use App\Models\EdiTransmission;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AggregatorApiTransport implements EdiTransportInterface
{
    public function send(EdiTransmission $transmission, string $payload, ?EdiConnection $connection = null): array
    {
        if (!$connection || empty($connection->endpoint_url)) {
            throw new RuntimeException('EDI API connection endpoint URL is not configured for this tenant.');
        }

        $timeout = max(5, min(60, (int) ($connection->timeout_seconds ?: config('edi.timeout_seconds', 20))));

        $request = Http::timeout($timeout)
            ->acceptJson()
            ->withHeaders([
                'X-Idempotency-Key'  => $transmission->control_reference ?: ('TX-' . $transmission->id),
                'X-EDI-Message-Type' => $transmission->message_type,
                'X-Carrier-SCAC'     => $transmission->carrier_scac,
                'X-Tenant-Company'   => (string) $transmission->company_id,
            ]);

        $authType = strtolower((string) ($connection->auth_type ?: 'bearer'));
        $apiKey = (string) ($connection->api_key ?? '');
        $apiSecret = (string) ($connection->api_secret ?? '');

        if ($authType === 'bearer' && $apiKey !== '') {
            $request = $request->withToken($apiKey);
        } elseif ($authType === 'basic' && $apiKey !== '') {
            $request = $request->withBasicAuth($apiKey, $apiSecret);
        } elseif ($authType === 'api_key_header' && $apiKey !== '') {
            $headerName = $connection->api_key_header ?: 'X-API-Key';
            $request = $request->withHeaders([$headerName => $apiKey]);
        }

        $body = [
            'provider'          => $connection->provider,
            'message_type'      => $transmission->message_type,
            'control_reference' => $transmission->control_reference,
            'carrier_scac'      => $transmission->carrier_scac,
            'sender_id'         => $connection->sender_id,
            'sender_qualifier'  => $connection->sender_qualifier,
            'file_name'         => $transmission->file_name,
            'format'            => in_array($transmission->message_type, ['FWB', 'FHL'], true) ? 'CARGO-IMP' : 'EDIFACT',
            'payload'           => $payload,
        ];

        $response = $request->post($connection->endpoint_url, $body);
        $httpStatus = $response->status();
        $rawResponse = $response->body();

        if ($response->failed()) {
            throw new RuntimeException("EDI Aggregator HTTP {$httpStatus}: " . mb_substr($rawResponse, 0, 500));
        }

        $json = $response->json() ?? [];
        $extId = $json['transaction_id']
            ?? $json['id']
            ?? $json['message_id']
            ?? $json['reference']
            ?? null;

        $remoteStatus = strtoupper((string) ($json['status'] ?? 'TRANSMITTED'));
        $acknowledged = in_array($remoteStatus, ['ACKNOWLEDGED', 'ACCEPTED', 'DELIVERED'], true);

        return [
            'status'                  => $acknowledged ? ($remoteStatus === 'ACKNOWLEDGED' ? 'ACKNOWLEDGED' : 'DELIVERED') : 'TRANSMITTED',
            'external_transaction_id' => $extId ? (string) $extId : null,
            'http_status'             => $httpStatus,
            'response_payload'        => mb_substr($rawResponse, 0, 2000),
            'ack_code'                => $json['ack_code'] ?? $transmission->ack_code,
            'acknowledged'            => $acknowledged,
        ];
    }
}
