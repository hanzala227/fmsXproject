<?php

namespace App\Services\Edi\Transmission;

use App\Jobs\DispatchCarrierEdiJob;
use App\Models\EdiConnection;
use App\Models\EdiTransmission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CarrierEdiDispatcher
{
    /**
     * Dispatch an EDI message to the designated carrier/aggregator pipeline.
     *
     * @param string $messageType (IFTMIN, VERMAS, FWB, FHL)
     * @param string $payload Full EDI formatted text string
     * @param string $fileName Target transmission file name
     * @param string $carrierScac Target carrier alpha code (e.g. MAEU, COSU, EK)
     * @param Model|null $shipment Associated shipment model
     * @param string $protocol API, SFTP, AS2, EMAIL, or LOCAL_GATEWAY
     * @param int|null $companyId Tenant ID
     * @param int|null $userId User ID triggering dispatch
     * @param bool $async Queue async background delivery
     * @return EdiTransmission
     */
    public function dispatch(
        string $messageType,
        string $payload,
        string $fileName,
        string $carrierScac = 'GENU',
        ?Model $shipment = null,
        string $protocol = 'SFTP',
        ?int $companyId = null,
        ?int $userId = null,
        bool $async = true
    ): EdiTransmission {
        $tenantId = $companyId ?? auth()->user()?->company_id ?? 1;
        $operatorId = $userId ?? auth()->id();

        $connection = EdiConnection::withoutGlobalScopes()
            ->where('company_id', $tenantId)
            ->where('is_active', true)
            ->latest('id')
            ->first();

        // 1. Archive EDI payload to secure tenant mailbox outbox
        $dateFolder = Carbon::now()->format('Y/m/d');
        $archivePath = "edi/tenants/{$tenantId}/{$carrierScac}/{$dateFolder}/{$fileName}";
        Storage::disk('local')->put($archivePath, $payload);

        // 2. Extract control reference from payload
        $controlRef = $this->extractControlRef($messageType, $payload);
        $ackCode = ($messageType === 'FWB' || $messageType === 'FHL') ? 'FMA' : 'CONTRL';

        // 3. Create persistence log in edi_transmissions
        $transmission = EdiTransmission::create([
            'company_id'        => $tenantId,
            'edi_connection_id' => $connection?->id,
            'user_id'           => $operatorId,
            'shipment_type'     => $shipment ? get_class($shipment) : null,
            'shipment_id'       => $shipment?->id,
            'message_type'      => strtoupper($messageType),
            'control_reference' => $controlRef,
            'file_name'         => $fileName,
            'carrier_scac'      => strtoupper($carrierScac),
            'protocol'          => strtoupper($protocol),
            'status'            => $async ? 'QUEUED' : 'DELIVERED',
            'ack_code'          => $ackCode,
            'payload_preview'   => Str::limit($payload, 450, '...'),
            'file_path'         => $archivePath,
            'dispatched_at'     => $async ? null : Carbon::now(),
            'acknowledged_at'   => $async ? null : Carbon::now(),
        ]);

        if ($async) {
            DispatchCarrierEdiJob::dispatch($transmission->id, $protocol);
        }

        return $transmission;
    }

    /**
     * Re-queue a failed or pending EDI transmission.
     */
    public function retry(EdiTransmission $transmission): EdiTransmission
    {
        $transmission->update([
            'status'        => 'QUEUED',
            'error_message' => null,
        ]);

        DispatchCarrierEdiJob::dispatch($transmission->id, $transmission->protocol ?: 'API');

        return $transmission->fresh();
    }

    /**
     * Process actual transport delivery (called by background queue worker).
     */
    public function processTransportDelivery(EdiTransmission $transmission, string $protocol = 'SFTP'): void
    {
        $transmission->increment('attempts');

        $connection = $transmission->connection
            ?: EdiConnection::withoutGlobalScopes()
                ->where('company_id', $transmission->company_id)
                ->where('is_active', true)
                ->latest('id')
                ->first();

        // Live API Aggregator Delivery when tenant has an active, non-sandbox connection
        if ($connection && !$connection->sandbox_mode && !empty($connection->endpoint_url)) {
            $payload = '';
            if ($transmission->file_path && Storage::disk('local')->exists($transmission->file_path)) {
                $payload = (string) Storage::disk('local')->get($transmission->file_path);
            }
            if ($payload === '') {
                $payload = (string) ($transmission->payload_preview ?? '');
            }

            $transport = new AggregatorApiTransport();
            $result = $transport->send($transmission, $payload, $connection);

            $transmission->update([
                'edi_connection_id'       => $connection->id,
                'status'                  => $result['status'],
                'external_transaction_id' => $result['external_transaction_id'],
                'http_status'             => $result['http_status'],
                'response_payload'        => $result['response_payload'],
                'ack_code'                => $result['ack_code'] ?? $transmission->ack_code,
                'dispatched_at'           => Carbon::now(),
                'acknowledged_at'         => !empty($result['acknowledged']) ? Carbon::now() : null,
                'error_message'           => null,
            ]);

            return;
        }

        // Sandbox / dev fallback when no live paid EDI connection is configured
        if (config('edi.allow_sandbox_fallback', true)) {
            $transmission->update([
                'status'           => 'DELIVERED',
                'response_payload' => json_encode([
                    'mode' => 'sandbox',
                    'note' => 'Delivered in sandbox mode (configure a live EDI API connection to transmit to carriers).',
                ]),
                'dispatched_at'    => Carbon::now(),
                'acknowledged_at'  => Carbon::now(),
                'error_message'    => null,
            ]);
            return;
        }

        throw new RuntimeException('No active live EDI API connection configured for tenant company #' . $transmission->company_id . '.');
    }

    /**
     * Extract control reference from EDIFACT or Cargo-IMP message.
     */
    protected function extractControlRef(string $type, string $payload): string
    {
        if ($type === 'IFTMIN' || $type === 'VERMAS') {
            // UNB segment 5th element is interchange control reference: UNB+UNOC:3+SENDER+RECEIVER+DATE:TIME+REF'
            if (preg_match('/UNB\+[^\+]+\+[^\+]+\+[^\+]+\+[^\+]+\+([^\+\:\']+)/', $payload, $matches)) {
                return trim($matches[1]);
            }
        } elseif ($type === 'FWB' || $type === 'FHL') {
            // Cargo-IMP line 2 (or MBI/) holds the MAWB; combine with unique suffix so every transmission has a unique idempotency key
            if (preg_match('/^(?:MBI\/)?(\d{3}-\d{8})/m', $payload, $matches)) {
                return strtoupper($type) . '-' . $matches[1] . '-' . date('ymdHis') . strtoupper(Str::random(3));
            }
            return strtoupper($type) . '-' . date('ymdHis') . strtoupper(Str::random(4));
        }

        return 'REF-' . strtoupper(Str::random(10));
    }
}
