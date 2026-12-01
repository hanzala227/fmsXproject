<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\EdiTransmission;
use App\Services\Edi\Transmission\CarrierEdiDispatcher;
use Illuminate\Support\Facades\Log;
use Exception;

class DispatchCarrierEdiJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of attempts.
     */
    public int $tries = 3;

    /**
     * Backoff intervals in seconds.
     */
    public array $backoff = [15, 45, 120];

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $transmissionId,
        public string $protocol = 'SFTP'
    ) {}

    /**
     * Execute the job.
     */
    public function handle(CarrierEdiDispatcher $dispatcher): void
    {
        $transmission = EdiTransmission::find($this->transmissionId);
        if (!$transmission) {
            Log::warning("DispatchCarrierEdiJob: Transmission #{$this->transmissionId} not found.");
            return;
        }

        try {
            $dispatcher->processTransportDelivery($transmission, $this->protocol);
            Log::info("DispatchCarrierEdiJob: Successfully processed transmission #{$transmission->id} via {$this->protocol}.");
        } catch (Exception $e) {
            Log::error("DispatchCarrierEdiJob: Delivery failed for transmission #{$transmission->id}: " . $e->getMessage());
            $transmission->update([
                'status' => 'FAILED',
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
