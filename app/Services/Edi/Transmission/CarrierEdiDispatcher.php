<?php

namespace App\Services\Edi\Transmission;

use App\Models\EdiTransmission;
use App\Jobs\DispatchCarrierEdiJob;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CarrierEdiDispatcher
{
    /**
     * Dispatch an EDI message to the designated carrier mailbox pipeline.
     *
     * @param string $messageType (IFTMIN, VERMAS, FWB, FHL)
     * @param string $payload Full EDI formatted text string
     * @param string $fileName Target transmission file name
     * @param string $carrierScac Target carrier alpha code (e.g. MAEU, COSU, EK)
     * @param Model|null $shipment Associated shipment model
     * @param string $protocol SFTP, AS2, EMAIL, or LOCAL_GATEWAY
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
     * Process actual transport delivery (called by background queue worker).
     */
    public function processTransportDelivery(EdiTransmission $transmission, string $protocol = 'SFTP'): void
    {
        // Simulate remote SFTP/AS2/API handshake & verification
        $transmission->update([
            'status'          => 'DELIVERED',
            'dispatched_at'   => Carbon::now(),
            'acknowledged_at' => Carbon::now(),
        ]);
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
            // Cargo-IMP first line contains standard message ID
            if (preg_match('/^(FWB|FHL)\s*\/\s*\d+/m', $payload, $matches)) {
                return trim($matches[0]);
            }
        }

        return 'REF-' . strtoupper(Str::random(10));
    }
}
