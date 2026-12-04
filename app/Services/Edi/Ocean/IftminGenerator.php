<?php

namespace App\Services\Edi\Ocean;

use App\Models\OceanExport;
use App\Services\Edi\Core\EdiMessage;
use App\Services\Edi\Core\EdiSegment;
use Illuminate\Support\Carbon;

class IftminGenerator
{
    protected OceanExport $shipment;
    protected string $senderId;
    protected string $receiverId;
    protected string $senderQualifier;
    protected string $receiverQualifier;

    public function __construct(
        OceanExport $shipment,
        ?string $senderId = null,
        ?string $receiverId = null,
        string $senderQualifier = 'ZZZ',
        string $receiverQualifier = 'ZZZ'
    ) {
        $this->shipment = $shipment->loadMissing([
            'company',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'pol',
            'pod',
            'placeOfReceipt',
            'finalDestination',
            'vessel',
            'containers.containerType',
            'carrier',
        ]);

        $this->senderId = $senderId ?: ($this->shipment->company?->name ? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $this->shipment->company->name), 0, 15)) : 'FREIGHTX');
        $this->receiverId = $receiverId ?: ($this->shipment->carrier?->code ?: ($this->shipment->carrier?->name ? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $this->shipment->carrier->name), 0, 15)) : 'CARRIER'));
        $this->senderQualifier = $senderQualifier ?: 'ZZZ';
        $this->receiverQualifier = $receiverQualifier ?: 'ZZZ';
    }

    public static function forShipment(
        OceanExport $shipment,
        ?string $senderId = null,
        ?string $receiverId = null,
        string $senderQualifier = 'ZZZ',
        string $receiverQualifier = 'ZZZ'
    ): self {
        return new self($shipment, $senderId, $receiverId, $senderQualifier, $receiverQualifier);
    }

    /**
     * Generate standard UN/EDIFACT D96A IFTMIN Message.
     */
    public function generate(): EdiMessage
    {
        $refNo = $this->shipment->booking_no ?: ($this->shipment->mbl_no ?: ($this->shipment->file_no ?: 'SI' . $this->shipment->id));
        $controlRef = 'IF' . date('ymd') . str_pad($this->shipment->id, 6, '0', STR_PAD_LEFT);

        $message = new EdiMessage(
            $this->senderId,
            $this->receiverId,
            'IFTMIN',
            'D',
            '96A',
            $controlRef,
            $this->senderQualifier,
            $this->receiverQualifier
        );

        // 1. BGM (Beginning of Message) - Code 340 = Shipping Instructions, Function 9 = Original
        $message->addSegment(new EdiSegment('BGM', [
            ['340', '', ''],
            $refNo,
            '9'
        ]));

        // 2. DTM (Dates)
        $now = now();
        $message->addSegment(new EdiSegment('DTM', [
            ['137', $now->format('YmdHi'), '203'] // Document date
        ]));

        if ($this->shipment->etd) {
            $etd = Carbon::parse($this->shipment->etd);
            $message->addSegment(new EdiSegment('DTM', [
                ['133', $etd->format('Ymd'), '102'] // Estimated departure date
            ]));
        }

        if ($this->shipment->eta) {
            $eta = Carbon::parse($this->shipment->eta);
            $message->addSegment(new EdiSegment('DTM', [
                ['132', $eta->format('Ymd'), '102'] // Estimated arrival date
            ]));
        }

        // 3. FTX (Free text - Description & Marks)
        if (!empty($this->shipment->description)) {
            $descLines = str_split($this->shipment->description, 70);
            $message->addSegment(new EdiSegment('FTX', [
                'AAA', // Goods description
                '',
                '',
                array_slice($descLines, 0, 5)
            ]));
        }

        if (!empty($this->shipment->mark)) {
            $markLines = str_split($this->shipment->mark, 70);
            $message->addSegment(new EdiSegment('FTX', [
                'AAR', // Shipping marks
                '',
                '',
                array_slice($markLines, 0, 5)
            ]));
        }

        // 4. RFF (References)
        if ($this->shipment->booking_no) {
            $message->addSegment(new EdiSegment('RFF', [['BN', $this->shipment->booking_no]]));
        }
        if ($this->shipment->mbl_no) {
            $message->addSegment(new EdiSegment('RFF', [['BM', $this->shipment->mbl_no]]));
        }
        if ($this->shipment->file_no) {
            $message->addSegment(new EdiSegment('RFF', [['AFO', $this->shipment->file_no]]));
        }
        if ($this->shipment->contract_no) {
            $message->addSegment(new EdiSegment('RFF', [['CT', $this->shipment->contract_no]]));
        }

        // 5. TDT (Details of Transport - Maritime)
        $vesselName = $this->shipment->vessel?->name ?: 'OCEAN VESSEL';
        $voyageNo = $this->shipment->voyage ?: '1';
        $carrierCode = $this->shipment->carrier?->code ?: 'OC';
        $message->addSegment(new EdiSegment('TDT', [
            '20', // Main-carriage transport
            $voyageNo,
            '1',  // Maritime transport mode
            ['11', '', 'Ship'], // Type of means of transport
            ['', '', '', $carrierCode], // Carrier
            '',
            '',
            ['', '', '', $vesselName] // Transport identification
        ]));

        // 6. LOC (Locations)
        // Port of Loading (LOC+9)
        $polCode = $this->shipment->pol?->code ?: ($this->shipment->pol?->unlocode ?: 'USNYC');
        $polName = $this->shipment->pol?->name ?: 'PORT OF LOADING';
        $message->addSegment(new EdiSegment('LOC', [
            '9',
            [$polCode, '139', '6', $polName]
        ]));

        // Port of Discharge (LOC+11)
        $podCode = $this->shipment->pod?->code ?: ($this->shipment->pod?->unlocode ?: 'DEHAM');
        $podName = $this->shipment->pod?->name ?: 'PORT OF DISCHARGE';
        $message->addSegment(new EdiSegment('LOC', [
            '11',
            [$podCode, '139', '6', $podName]
        ]));

        // Place of Receipt (LOC+88)
        if ($this->shipment->placeOfReceipt) {
            $message->addSegment(new EdiSegment('LOC', [
                '88',
                [$this->shipment->placeOfReceipt->code ?: 'RECEIPT', '139', '6', $this->shipment->placeOfReceipt->name]
            ]));
        }

        // Place of Delivery (LOC+7)
        if ($this->shipment->finalDestination) {
            $message->addSegment(new EdiSegment('LOC', [
                '7',
                [$this->shipment->finalDestination->code ?: 'FDEST', '139', '6', $this->shipment->finalDestination->name]
            ]));
        }

        // 7. NAD (Name and Address - Parties)
        // Shipper (NAD+CZ)
        $shipper = $this->shipment->dmShipper;
        $message->addSegment(new EdiSegment('NAD', [
            'CZ',
            [$shipper?->code ?: 'SHIPPER', '', '92'],
            [$shipper?->name ?: 'SHIPPER NAME', '', ''],
            [$shipper?->address ?: '100 TRADE STREET', '', ''],
            $shipper?->city ?: 'ORIGIN CITY',
            $shipper?->state ?: '',
            $shipper?->postal_code ?: '',
            $shipper?->country ?: 'US'
        ]));

        // Consignee (NAD+CN)
        $consignee = $this->shipment->dmConsignee;
        $message->addSegment(new EdiSegment('NAD', [
            'CN',
            [$consignee?->code ?: 'CONSIGNEE', '', '92'],
            [$consignee?->name ?: 'CONSIGNEE NAME', '', ''],
            [$consignee?->address ?: '200 HARBOR BLVD', '', ''],
            $consignee?->city ?: 'DESTINATION CITY',
            $consignee?->state ?: '',
            $consignee?->postal_code ?: '',
            $consignee?->country ?: 'DE'
        ]));

        // Notify Party (NAD+NI)
        $notify = $this->shipment->dmNotify ?: $consignee;
        $message->addSegment(new EdiSegment('NAD', [
            'NI',
            [$notify?->code ?: 'NOTIFY', '', '92'],
            [$notify?->name ?: 'NOTIFY PARTY NAME', '', ''],
            [$notify?->address ?: 'SAME AS CONSIGNEE', '', ''],
            $notify?->city ?: '',
            $notify?->state ?: '',
            $notify?->postal_code ?: '',
            $notify?->country ?: ''
        ]));

        // Forwarder (NAD+FW)
        $company = $this->shipment->company;
        $message->addSegment(new EdiSegment('NAD', [
            'FW',
            [$this->senderId, '', '92'],
            [$company?->name ?: 'FREIGHT FORWARDER', '', ''],
            [$company?->address ?: 'SUITE 500 FREIGHT WAY', '', ''],
            $company?->city ?: '',
            $company?->state ?: '',
            $company?->postal_code ?: '',
            $company?->country ?: 'US'
        ]));

        // 8. Containers & Goods Items (EQD, MEA, SEL, GID)
        $containers = $this->shipment->containers;
        $itemSeq = 1;

        if ($containers->isNotEmpty()) {
            foreach ($containers as $cnt) {
                $cntNo = strtoupper(trim($cnt->container_no ?: ('CONT' . $cnt->id)));
                $cntType = $cnt->containerType?->code ?: '40HC';

                // EQD (Equipment)
                $message->addSegment(new EdiSegment('EQD', [
                    'CN', // Container
                    $cntNo,
                    [$cntType, '102', '5'] // ISO container size & type code
                ]));

                // MEA (Measurements on Container)
                if ((float) $cnt->weight_kg > 0) {
                    $message->addSegment(new EdiSegment('MEA', [
                        'AAE', // Measurement application: Goods weight
                        'G',   // Gross weight
                        ['KGM', (string) round((float) $cnt->weight_kg, 2)]
                    ]));
                }

                if ((float) $cnt->measure_cbm > 0) {
                    $message->addSegment(new EdiSegment('MEA', [
                        'AAE',
                        'VOL', // Volume
                        ['MTQ', (string) round((float) $cnt->measure_cbm, 3)]
                    ]));
                }

                // SEL (Seal Number)
                if (!empty($cnt->seal_no)) {
                    $message->addSegment(new EdiSegment('SEL', [
                        $cnt->seal_no,
                        'SH' // Shipper seal
                    ]));
                }

                // GID (Goods Item Details)
                $pkgQty = $cnt->pkg_qty ? (string) $cnt->pkg_qty : '1';
                $message->addSegment(new EdiSegment('GID', [
                    (string) $itemSeq++,
                    [$pkgQty, 'CT', '67', 'CARTONS']
                ]));
            }
        } else {
            // Default generic equipment entry if no containers registered yet
            $message->addSegment(new EdiSegment('EQD', [
                'CN',
                'GENU0000000',
                ['40HC', '102', '5']
            ]));
            $message->addSegment(new EdiSegment('GID', [
                '1',
                ['1', 'CT', '67', 'PACKAGES']
            ]));
        }

        return $message;
    }
}
