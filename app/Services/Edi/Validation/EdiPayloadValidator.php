<?php

namespace App\Services\Edi\Validation;

use App\Models\AirExport;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;

class EdiPayloadValidator
{
    /**
     * Validate Ocean Export shipment for IFTMIN Shipping Instructions.
     *
     * @return array<int, string> List of human-readable validation errors
     */
    public function validateIftmin(OceanExport $shipment): array
    {
        $shipment->loadMissing(['dmShipper', 'dmConsignee', 'pol', 'pod', 'containers', 'carrier']);
        $errors = [];

        if (empty($shipment->booking_no) && empty($shipment->mbl_no)) {
            $errors[] = 'Booking Number or MBL Number is required for IFTMIN.';
        }
        if (!$shipment->pol) {
            $errors[] = 'Port of Loading (POL) is required.';
        }
        if (!$shipment->pod) {
            $errors[] = 'Port of Discharge (POD) is required.';
        }
        if (!$shipment->dmShipper) {
            $errors[] = 'Shipper party is required.';
        }
        if (!$shipment->dmConsignee) {
            $errors[] = 'Consignee party is required.';
        }
        if ($shipment->containers->isEmpty()) {
            $errors[] = 'At least one container is required for Ocean IFTMIN.';
        } else {
            foreach ($shipment->containers as $idx => $cnt) {
                if (empty(trim((string) $cnt->container_no))) {
                    $errors[] = 'Container #' . ($idx + 1) . ' is missing a Container Number.';
                }
            }
        }

        return $errors;
    }

    /**
     * Validate Ocean Export container for SOLAS VERMAS VGM.
     *
     * @return array<int, string>
     */
    public function validateVermas(OceanExport $shipment, ?OceanExportContainer $container = null, ?float $weight = null): array
    {
        $shipment->loadMissing(['dmShipper', 'pol']);
        $targetContainer = $container ?: $shipment->containers()->first();
        $errors = [];

        if (empty($shipment->booking_no) && empty($shipment->mbl_no)) {
            $errors[] = 'Booking Number or MBL Number is required for SOLAS VGM.';
        }
        if (!$targetContainer || empty(trim((string) $targetContainer->container_no))) {
            $errors[] = 'A valid Container Number is required for SOLAS VERMAS.';
        }
        $effectiveWeight = $weight ?? (float) ($targetContainer?->weight_kg ?? 0);
        if ($effectiveWeight <= 0) {
            $errors[] = 'Verified Gross Mass (weight in kg) must be greater than 0.';
        }

        return $errors;
    }

    /**
     * Validate Air Export shipment for IATA Cargo-IMP FWB/16 or FHL/4.
     *
     * @return array<int, string>
     */
    public function validateAirCargoImp(AirExport $shipment, string $type = 'FWB'): array
    {
        $shipment->loadMissing(['dmShipper', 'dmConsignee', 'depPort', 'dstPort', 'hbls']);
        $errors = [];

        $digits = preg_replace('/[^0-9]/', '', (string) $shipment->mawb_no);
        if (strlen($digits) < 11) {
            $errors[] = 'Valid 11-digit MAWB Number (e.g. 176-12345675) is required.';
        }
        if (!$shipment->depPort) {
            $errors[] = 'Departure Airport is required.';
        }
        if (!$shipment->dstPort) {
            $errors[] = 'Destination Airport is required.';
        }
        if (!$shipment->dmShipper) {
            $errors[] = 'Shipper party is required.';
        }
        if (!$shipment->dmConsignee) {
            $errors[] = 'Consignee party is required.';
        }
        if ((float) ($shipment->gross_weight ?? 0) <= 0) {
            $errors[] = 'Gross Weight must be greater than 0.';
        }
        if (strtoupper($type) === 'FHL' && $shipment->hbls->isEmpty()) {
            $errors[] = 'At least one House Air Waybill (HAWB) is required for FHL/4.';
        }

        return $errors;
    }
}
