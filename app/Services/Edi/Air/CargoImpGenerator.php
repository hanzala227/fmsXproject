<?php

namespace App\Services\Edi\Air;

use App\Models\AirExport;
use App\Models\AirExportHbl;
use Illuminate\Support\Carbon;

class CargoImpGenerator
{
    protected AirExport $shipment;

    public function __construct(AirExport $shipment)
    {
        $this->shipment = $shipment->loadMissing([
            'company',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'depPort',
            'dstPort',
            'hbls.shipper',
            'hbls.consignee',
        ]);
    }

    public static function forShipment(AirExport $shipment): self
    {
        return new self($shipment);
    }

    /**
     * Generate IATA Cargo-IMP FWB/16 (Electronic Master Air Waybill).
     */
    public function generateFwb(): string
    {
        $lines = [];

        // Header: FWB/16
        $lines[] = 'FWB/16';

        // AWB Identification & Routing / Weight Summary
        // Format: 176-12345675LHRJFK/T10K1250.0MC0.85
        $rawMawb = preg_replace('/[^0-9]/', '', (string) $this->shipment->mawb_no);
        $prefix = substr($rawMawb, 0, 3) ?: '000';
        $serial = substr($rawMawb, 3, 8) ?: '00000000';
        $formattedMawb = "{$prefix}-{$serial}";

        $origin = strtoupper(substr($this->shipment->depPort?->code ?: 'LHR', 0, 3));
        $dest = strtoupper(substr($this->shipment->dstPort?->code ?: 'JFK', 0, 3));

        $pieces = (int) ($this->shipment->pkg_qty ?: 1);
        $weight = (float) ($this->shipment->gross_weight ?: 100.0);
        $weightStr = 'K' . number_format($weight, 1, '.', '');

        $vol = (float) ($this->shipment->volume ?: 0.5);
        $volStr = 'MC' . number_format($vol, 2, '.', '');

        $lines[] = "{$formattedMawb}{$origin}{$dest}/T{$pieces}{$weightStr}{$volStr}";

        // Flight details (FLT/EK201/25)
        if (!empty($this->shipment->flight_no)) {
            $flightCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', $this->shipment->flight_no));
            $flightDay = $this->shipment->etd ? Carbon::parse($this->shipment->etd)->format('d') : date('d');
            $lines[] = "FLT/{$flightCode}/{$flightDay}";
        }

        // Routing (RTG/LHRJFK)
        $lines[] = "RTG/{$origin}{$dest}";

        // Shipper Details (SHP)
        $shipper = $this->shipment->dmShipper;
        $shpName = strtoupper(substr(self::sanitize($shipper?->name ?: 'SHIPPER NAME'), 0, 35));
        $shpAddr = strtoupper(substr(self::sanitize($shipper?->address ?: '10 INDUSTRIAL WAY'), 0, 35));
        $shpCity = strtoupper(substr(self::sanitize($shipper?->city ?: 'LONDON'), 0, 17));
        $shpCountry = strtoupper(substr(self::sanitize($shipper?->country ?: 'GB'), 0, 2));

        $lines[] = 'SHP';
        $lines[] = "/NAME/{$shpName}";
        $lines[] = "/ADR/{$shpAddr}";
        $lines[] = "/LOC/{$shpCity}/POSTAL/{$shpCountry}";

        // Consignee Details (CNE)
        $consignee = $this->shipment->dmConsignee;
        $cneName = strtoupper(substr(self::sanitize($consignee?->name ?: 'CONSIGNEE NAME'), 0, 35));
        $cneAddr = strtoupper(substr(self::sanitize($consignee?->address ?: '500 BROADWAY'), 0, 35));
        $cneCity = strtoupper(substr(self::sanitize($consignee?->city ?: 'NEW YORK'), 0, 17));
        $cneCountry = strtoupper(substr(self::sanitize($consignee?->country ?: 'US'), 0, 2));

        $lines[] = 'CNE';
        $lines[] = "/NAME/{$cneName}";
        $lines[] = "/ADR/{$cneAddr}";
        $lines[] = "/LOC/{$cneCity}/POSTAL/{$cneCountry}";

        // Charge Declarations (CVD)
        // CVD/USD/PP/PP/NVD/NCV/XXX
        $term = strtoupper($this->shipment->freight_term ?: 'PP') === 'COLLECT' ? 'CC' : 'PP';
        $lines[] = "CVD/USD/{$term}/{$term}/NVD/NCV/XXX";

        // Rate Description (RTD)
        $rate = (float) ($this->shipment->selling_rate ?: 4.50);
        $chargeable = (float) ($this->shipment->chargeable_weight ?: $weight);
        $totalCharge = round($chargeable * $rate, 2);

        $lines[] = "RTD/1/P{$pieces}/K" . number_format($chargeable, 1, '.', '') . "/C/W" . number_format($chargeable, 1, '.', '') . "/R" . number_format($rate, 2, '.', '') . "/T" . number_format($totalCharge, 2, '.', '');
        
        $cargoDesc = strtoupper(substr(self::sanitize($this->shipment->label_description ?: 'GENERAL CONSOLIDATED CARGO'), 0, 20));
        $lines[] = "/NG/{$cargoDesc}";

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Generate IATA Cargo-IMP FHL/4 (Electronic House Waybill Consolidation List).
     */
    public function generateFhl(): string
    {
        $lines = [];

        // Header: FHL/4
        $lines[] = 'FHL/4';

        // Master Identification (MBI)
        $rawMawb = preg_replace('/[^0-9]/', '', (string) $this->shipment->mawb_no);
        $prefix = substr($rawMawb, 0, 3) ?: '000';
        $serial = substr($rawMawb, 3, 8) ?: '00000000';
        $formattedMawb = "{$prefix}-{$serial}";

        $origin = strtoupper(substr($this->shipment->depPort?->code ?: 'LHR', 0, 3));
        $dest = strtoupper(substr($this->shipment->dstPort?->code ?: 'JFK', 0, 3));

        $totalPieces = (int) ($this->shipment->pkg_qty ?: 1);
        $totalWeight = (float) ($this->shipment->gross_weight ?: 100.0);

        $lines[] = "MBI/{$formattedMawb}{$origin}{$dest}/T{$totalPieces}K" . number_format($totalWeight, 1, '.', '');

        // House Waybills (HBS)
        $hbls = $this->shipment->hbls;
        if ($hbls->isNotEmpty()) {
            foreach ($hbls as $hbl) {
                $hblNo = strtoupper(self::sanitize($hbl->hawb_no ?: ('HBL' . $hbl->id)));
                $hblPieces = (int) ($hbl->pkg_qty ?: 1);
                $hblWeight = (float) ($hbl->gross_weight ?: 50.0);
                $hblDesc = strtoupper(substr(self::sanitize($hbl->description ?: ($hbl->commodity ?: 'GENERAL CARGO')), 0, 15));

                $lines[] = "HBS/{$hblNo}/{$origin}{$dest}/{$hblPieces}/K" . number_format($hblWeight, 1, '.', '') . "/{$hblDesc}";

                // Shipper
                $shp = $hbl->shipper ?: $this->shipment->dmShipper;
                $lines[] = 'SHP';
                $lines[] = '/NAME/' . strtoupper(substr(self::sanitize($shp?->name ?: 'HOUSE SHIPPER'), 0, 35));
                $lines[] = '/ADR/' . strtoupper(substr(self::sanitize($shp?->address ?: 'ORIGIN ADDRESS'), 0, 35));

                // Consignee
                $cne = $hbl->consignee ?: $this->shipment->dmConsignee;
                $lines[] = 'CNE';
                $lines[] = '/NAME/' . strtoupper(substr(self::sanitize($cne?->name ?: 'HOUSE CONSIGNEE'), 0, 35));
                $lines[] = '/ADR/' . strtoupper(substr(self::sanitize($cne?->address ?: 'DESTINATION ADDRESS'), 0, 35));
            }
        } else {
            // Default single house bill entry
            $lines[] = "HBS/HBL001/{$origin}{$dest}/{$totalPieces}/K" . number_format($totalWeight, 1, '.', '') . "/GENERAL CARGO";
            $lines[] = 'SHP';
            $lines[] = '/NAME/CONSOLIDATED SHIPPER';
            $lines[] = '/ADR/CARGO TERMINAL 1';
            $lines[] = 'CNE';
            $lines[] = '/NAME/CONSOLIDATED CONSIGNEE';
            $lines[] = '/ADR/CARGO TERMINAL 2';
        }

        return implode("\r\n", $lines) . "\r\n";
    }

    protected static function sanitize(?string $text): string
    {
        if (!$text) return '';
        return preg_replace('/[^A-Za-z0-9 \-\.]/', '', trim($text));
    }
}
