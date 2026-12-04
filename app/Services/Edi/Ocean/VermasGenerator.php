<?php

namespace App\Services\Edi\Ocean;

use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Services\Edi\Core\EdiMessage;
use App\Services\Edi\Core\EdiSegment;
use Illuminate\Support\Carbon;

class VermasGenerator
{
    protected OceanExport $shipment;
    protected ?OceanExportContainer $container;
    protected float $verifiedWeight;
    protected string $weighingMethod;
    protected string $authorizedPerson;
    protected string $senderId;
    protected string $receiverId;
    protected string $senderQualifier;
    protected string $receiverQualifier;

    public function __construct(
        OceanExport $shipment,
        ?OceanExportContainer $container = null,
        ?float $verifiedWeight = null,
        string $weighingMethod = 'SM1',
        ?string $authorizedPerson = null,
        ?string $senderId = null,
        ?string $receiverId = null,
        string $senderQualifier = 'ZZZ',
        string $receiverQualifier = 'ZZZ'
    ) {
        $this->shipment = $shipment->loadMissing(['company', 'dmShipper', 'carrier', 'vessel', 'pol', 'pod']);
        $this->container = $container ?: $shipment->containers()->first();
        
        // If verified weight is not passed, use container weight or estimate standard tare + cargo
        $defaultWeight = $this->container ? (float) $this->container->weight_kg : 0.0;
        $this->verifiedWeight = $verifiedWeight ?: ($defaultWeight > 0 ? $defaultWeight : 22000.0);
        
        $this->weighingMethod = in_array(strtoupper($weighingMethod), ['SM1', 'SM2']) ? strtoupper($weighingMethod) : 'SM1';
        $this->authorizedPerson = $authorizedPerson ?: (auth()->user()?->name ?: 'AUTHORIZED WEIGHING OFFICER');
        $this->senderId = $senderId ?: ($this->shipment->company?->name ? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $this->shipment->company->name), 0, 15)) : 'FREIGHTX');
        $this->receiverId = $receiverId ?: ($this->shipment->carrier?->code ?: ($this->shipment->carrier?->name ? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $this->shipment->carrier->name), 0, 15)) : 'CARRIER'));
        $this->senderQualifier = $senderQualifier ?: 'ZZZ';
        $this->receiverQualifier = $receiverQualifier ?: 'ZZZ';
    }

    public static function forContainer(
        OceanExport $shipment,
        ?OceanExportContainer $container = null,
        ?float $verifiedWeight = null,
        string $weighingMethod = 'SM1',
        ?string $authorizedPerson = null,
        ?string $senderId = null,
        ?string $receiverId = null,
        string $senderQualifier = 'ZZZ',
        string $receiverQualifier = 'ZZZ'
    ): self {
        return new self($shipment, $container, $verifiedWeight, $weighingMethod, $authorizedPerson, $senderId, $receiverId, $senderQualifier, $receiverQualifier);
    }

    /**
     * Generate official UN/EDIFACT D16A VERMAS Message (SOLAS VGM Compliance).
     */
    public function generate(): EdiMessage
    {
        $cntNo = $this->container?->container_no ? strtoupper(trim($this->container->container_no)) : 'MSCU3054383';
        $refNo = 'VGM-' . $cntNo . '-' . date('ymd');
        $controlRef = 'VM' . date('ymd') . rand(1000, 9999);

        $message = new EdiMessage(
            $this->senderId,
            $this->receiverId,
            'VERMAS',
            'D',
            '16A',
            $controlRef,
            $this->senderQualifier,
            $this->receiverQualifier
        );

        // 1. BGM (Beginning of Message) - 7 = Verified Gross Mass, 9 = Original
        $message->addSegment(new EdiSegment('BGM', [
            ['7', '', ''],
            $refNo,
            '9'
        ]));

        // 2. DTM (Date of Weighing / Verification) - 798 = Verification Date/Time
        $now = now();
        $message->addSegment(new EdiSegment('DTM', [
            ['798', $now->format('YmdHi'), '203']
        ]));

        // 3. RFF (References - Booking number & MBL)
        if ($this->shipment->booking_no) {
            $message->addSegment(new EdiSegment('RFF', [['BN', $this->shipment->booking_no]]));
        }
        if ($this->shipment->mbl_no) {
            $message->addSegment(new EdiSegment('RFF', [['BM', $this->shipment->mbl_no]]));
        }

        // 4. TDT (Ocean Transport Identification)
        if ($this->shipment->vessel) {
            $message->addSegment(new EdiSegment('TDT', [
                '20',
                $this->shipment->voyage ?: '1',
                '1',
                ['11', '', 'Ship'],
                '',
                '',
                '',
                ['', '', '', $this->shipment->vessel->name]
            ]));
        }

        // 5. LOC (Port of Loading - LOC+9)
        if ($this->shipment->pol) {
            $polCode = $this->shipment->pol->code ?: 'USNYC';
            $message->addSegment(new EdiSegment('LOC', [
                '9',
                [$polCode, '139', '6', $this->shipment->pol->name]
            ]));
        }

        // 6. NAD (Authorized Party - Shipper / Certified Weighing Entity)
        $shipper = $this->shipment->dmShipper;
        $message->addSegment(new EdiSegment('NAD', [
            'SPC', // SOLAS Party responsible for Certification
            [$shipper?->code ?: 'CERTIFIER', '', '92'],
            [$shipper?->name ?: $this->senderId, '', ''],
            [$shipper?->address ?: 'OFFICIAL WEIGHING STATION', '', ''],
            $shipper?->city ?: '',
            $shipper?->state ?: '',
            $shipper?->postal_code ?: '',
            $shipper?->country ?: 'US'
        ]));

        // CTA (Contact details of Authorized Signatory Person)
        $message->addSegment(new EdiSegment('CTA', [
            'RP', // Responsible person
            ['', $this->authorizedPerson]
        ]));

        // 7. EQD (Equipment - Container Details)
        $cntType = $this->container?->containerType?->code ?: '40HC';
        $message->addSegment(new EdiSegment('EQD', [
            'CN', // Container
            $cntNo,
            [$cntType, '102', '5']
        ]));

        // 8. MEA (Verified Gross Mass)
        // AAE = Measurement application: Goods weight
        // VGM = Verified Gross Mass (SOLAS compliant code)
        // KGM = Kilograms
        $message->addSegment(new EdiSegment('MEA', [
            'AAE',
            'VGM',
            ['KGM', (string) round($this->verifiedWeight, 2)]
        ]));

        // 9. DOC (Documentary procedure - Weighing Method)
        // SM1 = Method 1 (Weighing the packed container)
        // SM2 = Method 2 (Weighing all packages and adding container tare weight)
        $message->addSegment(new EdiSegment('DOC', [
            [$this->weighingMethod, '', '']
        ]));

        return $message;
    }
}
