<?php

namespace App\Services\Edi\Transmission;

use App\Models\EdiConnection;
use App\Models\EdiTransmission;

interface EdiTransportInterface
{
    /**
     * Send an EDI payload to the external provider and return delivery metadata.
     *
     * @return array{
     *   status: string,
     *   external_transaction_id: ?string,
     *   http_status: ?int,
     *   response_payload: ?string,
     *   ack_code: ?string,
     *   acknowledged: bool
     * }
     */
    public function send(EdiTransmission $transmission, string $payload, ?EdiConnection $connection = null): array;
}
