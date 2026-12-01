<?php

namespace App\Services\Tracking;

use App\Models\CarrierApiConfig;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use App\Models\OceanExport;
use App\Models\ShipmentTracking;
use App\Models\TrackingEvent;
use App\Services\Tracking\Contracts\CarrierTrackingInterface;
use App\Services\Tracking\Drivers\ShipmentBeatDriver;
use App\Services\Tracking\DTO\TrackingResultDTO;
use Exception;
use Illuminate\Database\Eloquent\Model;

class TrackingManager
{
    /**
     * Resolve the appropriate carrier driver (ShipmentBeat as unified ocean aggregator).
     */
    public static function driver(?string $carrierCode = null, ?string $trackingNumber = null): CarrierTrackingInterface
    {
        try {
            $config = CarrierApiConfig::getCarrier('shipmentbeat');
        } catch (\Throwable $e) {
            $config = null;
        }

        return new ShipmentBeatDriver($config);
    }

    /**
     * Auto-detect carrier code from standard ISO container prefix (BIC code).
     */
    public static function detectCarrierFromPrefix(string $trackingNumber): string
    {
        return ShipmentBeatDriver::resolveCarrierCode($trackingNumber);
    }

    /**
     * Perform live tracking sync via real carrier API and persist records in database.
     *
     * @throws Exception when tracking not found or carrier API fails
     */
    public static function syncTracking(
        string $trackingNumber,
        string $type = 'container',
        array $options = [],
        ?Model $shipment = null,
        ?string $carrierCode = null
    ): ShipmentTracking {
        $cleanNumber = strtoupper(trim($trackingNumber));

        if (strlen($cleanNumber) < 4) {
            throw new Exception("Please provide a valid tracking or container number (minimum 4 characters).");
        }

        $companyId = auth()->check() ? auth()->user()->company_id : ($shipment->company_id ?? null);
        $isSuperAdmin = auth()->check() && auth()->user()->isSuperAdmin();

        // Check if this container or MBL belongs to an existing shipment in database (strictly tenant-scoped)
        if (!$shipment && ($companyId || $isSuperAdmin)) {
            $matchedImportContainer = OceanImportContainer::with(['oceanImport.pol', 'oceanImport.pod', 'oceanImport.carrier'])
                ->where('container_no', $cleanNumber)
                ->when($companyId, fn($q) => $q->whereHas('oceanImport', fn($sq) => $sq->where('company_id', $companyId)))
                ->first();
            if ($matchedImportContainer && $matchedImportContainer->oceanImport) {
                $shipment = $matchedImportContainer->oceanImport;
            } else {
                $matchedExportContainer = \App\Models\OceanExportContainer::with(['oceanExport.pol', 'oceanExport.pod', 'oceanExport.carrier'])
                    ->where('container_no', $cleanNumber)
                    ->when($companyId, fn($q) => $q->whereHas('oceanExport', fn($sq) => $sq->where('company_id', $companyId)))
                    ->first();
                if ($matchedExportContainer && $matchedExportContainer->oceanExport) {
                    $shipment = $matchedExportContainer->oceanExport;
                } else {
                    $matchedImport = OceanImport::with(['pol', 'pod', 'carrier'])
                        ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                        ->where(fn($q) => $q->where('mbl_no', $cleanNumber)->orWhere('file_no', $cleanNumber))
                        ->first();
                    if ($matchedImport) {
                        $shipment = $matchedImport;
                    } else {
                        $matchedExport = \App\Models\OceanExport::with(['pol', 'pod', 'carrier'])
                            ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                            ->where(fn($q) => $q->where('mbl_no', $cleanNumber)->orWhere('file_no', $cleanNumber))
                            ->first();
                        if ($matchedExport) {
                            $shipment = $matchedExport;
                        }
                    }
                }
            }
        }

        // Pass carrier context in options if provided
        if (!empty($carrierCode) && strtolower($carrierCode) !== 'shipmentbeat' && empty($options['carrier_code'])) {
            $options['carrier_code'] = $carrierCode;
        }

        // Resolve carrier driver and execute API call
        $driver = static::driver($carrierCode, $cleanNumber);
        $result = $driver->track($cleanNumber, $type, $options);

        $companyId = $companyId ?: ($shipment->company_id ?? null);

        // Find or create ShipmentTracking record (tenant-scoped)
        $tracking = ShipmentTracking::where('tracking_number', $cleanNumber)
            ->when($companyId, fn($q) => $q->where('company_id', $companyId))
            ->when($shipment, fn($q) => $q->where('trackable_type', get_class($shipment))->where('trackable_id', $shipment->getKey()))
            ->first()
            ?: ShipmentTracking::where('tracking_number', $cleanNumber)
                ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->first()
                ?: new ShipmentTracking();

        $statusToSet = $result->currentStatus ?: 'booked';
        $progressToSet = $result->progressPercentage ?? 0;

        // Carrier API is the single source of truth.
        // Never fall back to dummy local ERP shipment records.
        $originLocode = $result->originLocode;
        $originName = $result->originName;
        $destinationLocode = $result->destinationLocode;
        $destinationName = $result->destinationName;
        $vesselName = $result->vesselName;
        $voyageNo = $result->voyageNo;
        $etd = $result->etd;
        $atd = $result->atd;
        $eta = $result->eta;
        $ata = $result->ata;

        $tracking->fill([
            'company_id' => $companyId ?: $tracking->company_id,
            'carrier_code' => $result->carrierCode ?: ($tracking->carrier_code ?: ($shipment?->carrier?->code ?? null)),
            'tracking_type' => $result->trackingType ?: ($tracking->tracking_type ?: 'container'),
            'tracking_number' => $cleanNumber,
            'current_status' => $statusToSet,
            'status_description' => $result->statusDescription ?: $tracking->status_description,
            'progress_percentage' => $progressToSet,
            'origin_locode' => $originLocode,
            'origin_name' => $originName,
            'destination_locode' => $destinationLocode,
            'destination_name' => $destinationName,
            'vessel_name' => $vesselName,
            'voyage_no' => $voyageNo,
            'etd' => $etd,
            'atd' => $atd,
            'eta' => $eta,
            'ata' => $ata,
            'last_polled_at' => now(),
            'raw_payload' => $result->rawPayload ?: $tracking->raw_payload,
        ]);

        if ($shipment) {
            $tracking->trackable_type = get_class($shipment);
            $tracking->trackable_id = $shipment->getKey();
        }

        $tracking->save();

        // Wipe any previously cached non-manual events and persist real carrier events
        TrackingEvent::where('shipment_tracking_id', $tracking->id)
            ->where('is_manual', false)
            ->delete();

        foreach ($result->events as $eventDto) {
            $data = $eventDto->toArray();
            $data['shipment_tracking_id'] = $tracking->id;
            TrackingEvent::create($data);
        }

        return $tracking->load(['events', 'timelineEvents']);
    }
}
