<?php

namespace App\Services;

use App\Models\AirImport;
use App\Models\Company;
use App\Models\OceanImport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class ArrivalNoticeBuilder
{
    public static function fromOceanImport(OceanImport $shipment, ?int $hblId = null): array
    {
        $shipment->loadMissing([
            'office',
            'carrier',
            'vessel',
            'portOfLoading.country',
            'portOfDischarge.country',
            'placeOfDelivery.country',
            'finalDestination.country',
            'cyLocation',
            'cfsLocation',
            'dmCustomer',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'containers.containerType',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.customer',
            'hbls.cfsLocation',
            'hbls.deliveryLocation',
            'hbls.containers.containerType',
            'hbls.oceanImportCharges',
            'hbls.charges',
            'charges',
        ]);

        $company = self::resolveCompany($shipment->company_id);
        $targetHbls = $shipment->hbls;
        if ($hblId) {
            $filtered = $targetHbls->where('id', $hblId)->values();
            if ($filtered->isNotEmpty()) {
                $targetHbls = $filtered;
            }
        }

        $pages = [];
        $modeLabel = strtoupper((string) ($shipment->ship_mode ?: 'FCL'));
        $docTitle = "Sea Freight {$modeLabel} Arrival Notice";
        $footerTitle = strtoupper((string) ($company?->name ?: 'FREITX')) . " | SEA FREIGHT {$modeLabel} ARRIVAL NOTICE";

        if ($targetHbls->isNotEmpty()) {
            foreach ($targetHbls as $hbl) {
                $shipper = $hbl->shipper ?? $shipment->dmShipper;
                $consignee = $hbl->consignee ?? $shipment->dmConsignee;
                $notify = $hbl->notifyParty ?? $shipment->dmNotify;
                $availableAt = $hbl->cfsLocation ?? $hbl->deliveryLocation ?? $shipment->cfsLocation ?? $shipment->cyLocation;

                $containers = $hbl->containers->isNotEmpty() ? $hbl->containers : $shipment->containers;
                $containerRows = [];
                $totalQty = 0.0;
                $totalWeight = 0.0;
                $totalVolume = 0.0;
                $pkgUnit = '';

                foreach ($containers as $cnt) {
                    $qty = (float) ($cnt->pivot->pkg_qty ?? $cnt->pkg_qty ?? 0);
                    $wt = (float) ($cnt->pivot->weight_kg ?? $cnt->weight_kg ?? 0);
                    $vol = (float) ($cnt->pivot->measure_cbm ?? $cnt->measure_cbm ?? 0);
                    $u = (string) ($cnt->pivot->pkg_unit ?? '');
                    if ($pkgUnit === '' && $u !== '') {
                        $pkgUnit = $u;
                    }
                    $totalQty += $qty;
                    $totalWeight += $wt;
                    $totalVolume += $vol;

                    $typeName = trim((string) (($cnt->containerType?->name ?? '') . ' ' . ($shipment->ship_mode ?: 'FCL')));
                    $containerRows[] = [
                        'container_no' => $cnt->container_no ?? '',
                        'seal_no'      => $cnt->seal_no ?? '',
                        'type'         => $typeName,
                        'weight'       => number_format($wt, 2) . ' KG',
                        'volume'       => number_format($vol, 2) . ' M3',
                        'packs'        => self::formatQty($qty),
                    ];
                }

                $chargeSource = $hbl->oceanImportCharges->isNotEmpty()
                    ? $hbl->oceanImportCharges
                    : ($hbl->charges->isNotEmpty() ? $hbl->charges : $shipment->charges);

                [$chargeRows, $chargeTotal, $chargeCurrency] = self::mapCharges($chargeSource);

                $billToName = $hbl->customer?->name ?? $consignee?->name ?? $shipment->dmCustomer?->name ?? '';
                $polName = self::formatPort($shipment->portOfLoading);
                $podName = self::formatPort($shipment->portOfDischarge);
                $destName = self::formatPort($shipment->finalDestination ?? $shipment->placeOfDelivery ?? $shipment->portOfDischarge);

                $pages[] = [
                    'doc_title'         => $docTitle,
                    'footer_title'      => $footerTitle,
                    'hbl_label'         => 'HOUSE BILL OF LADING',
                    'hbl_no'            => $hbl->hbl_no ?? '',
                    'mbl_label'         => 'OCEAN BILL OF LADING',
                    'mbl_no'            => $shipment->mbl_no ?? '',
                    'consignee_header'  => self::partyLines($consignee),
                    'shipper'           => self::partyLines($shipper),
                    'consignee'         => self::partyLines($consignee),
                    'notify'            => self::partyLines($notify, true),
                    'available_at'      => self::partyLines($availableAt, true),
                    'release_type'      => strtoupper((string) ($shipment->obl_type ?: ($shipment->is_ror ? 'TELEX / RELEASE ON RECEIPT' : 'ORIGINAL BILL'))),
                    'payment_term'      => strtoupper((string) ($shipment->freight_term ? 'FREIGHT ' . $shipment->freight_term : 'FREIGHT PREPAID')),
                    'carrier'           => $shipment->carrier?->name ?? '',
                    'reference_no'      => trim((string) ($hbl->po_no ?: ($shipment->file_no ?? ''))),
                    'marks'             => (string) ($hbl->hbl_mark ?? $shipment->mark ?? ''),
                    'description'       => (string) ($hbl->hbl_description ?? $shipment->description ?? ''),
                    'packages'          => $totalQty > 0 ? trim(self::formatQty($totalQty) . ' ' . strtoupper($pkgUnit ?: 'PCS')) : '',
                    'weight'            => number_format($totalWeight, 2) . ' KG',
                    'volume'            => number_format($totalVolume, 2) . ' M3',
                    'chargeable'        => number_format(max($totalWeight, $totalVolume * 1000), 2),
                    'est_delivery'      => self::formatDate($shipment->door_delivery_date ?? $shipment->final_eta ?? $shipment->eta),
                    'collected_from'    => $polName,
                    'collected_etd'     => self::formatDate($shipment->etd),
                    'delivered_to'      => $destName,
                    'delivered_eta'     => self::formatDate($shipment->final_eta ?? $shipment->eta),
                    'routing'           => [
                        'mode'       => 'SEA',
                        'vessel_col' => 'Vessel / Voyage / IMO (Lloyds)',
                        'vessel_val' => trim(($shipment->vessel?->name ?? '') . ($shipment->voyage ? ' / ' . $shipment->voyage : '')),
                        'load'       => $polName,
                        'disch'      => $podName,
                        'etd'        => self::formatDate($shipment->etd),
                        'eta'        => self::formatDate($shipment->eta),
                        'atd'        => self::formatDate($shipment->atd),
                        'ata'        => self::formatDate($shipment->ata),
                    ],
                    'show_containers'   => true,
                    'containers'        => $containerRows,
                    'invoice_to'        => $billToName,
                    'charges'           => $chargeRows,
                    'charge_currency'   => $chargeCurrency,
                    'charge_total'      => $chargeTotal,
                ];
            }
        } else {
            $containerRows = [];
            $totalQty = 0.0;
            $totalWeight = 0.0;
            $totalVolume = 0.0;
            foreach ($shipment->containers as $cnt) {
                $qty = (float) ($cnt->pkg_qty ?? 0);
                $wt = (float) ($cnt->weight_kg ?? 0);
                $vol = (float) ($cnt->measure_cbm ?? 0);
                $totalQty += $qty;
                $totalWeight += $wt;
                $totalVolume += $vol;

                $containerRows[] = [
                    'container_no' => $cnt->container_no ?? '',
                    'seal_no'      => $cnt->seal_no ?? '',
                    'type'         => trim((string) (($cnt->containerType?->name ?? '') . ' ' . ($shipment->ship_mode ?: 'FCL'))),
                    'weight'       => number_format($wt, 2) . ' KG',
                    'volume'       => number_format($vol, 2) . ' M3',
                    'packs'        => self::formatQty($qty),
                ];
            }
            [$chargeRows, $chargeTotal, $chargeCurrency] = self::mapCharges($shipment->charges);
            $polName = self::formatPort($shipment->portOfLoading);
            $podName = self::formatPort($shipment->portOfDischarge);
            $destName = self::formatPort($shipment->finalDestination ?? $shipment->placeOfDelivery ?? $shipment->portOfDischarge);

            $pages[] = [
                'doc_title'         => $docTitle,
                'footer_title'      => $footerTitle,
                'hbl_label'         => 'HOUSE BILL OF LADING',
                'hbl_no'            => $shipment->sub_bl_no ?? '',
                'mbl_label'         => 'OCEAN BILL OF LADING',
                'mbl_no'            => $shipment->mbl_no ?? '',
                'consignee_header'  => self::partyLines($shipment->dmConsignee),
                'shipper'           => self::partyLines($shipment->dmShipper),
                'consignee'         => self::partyLines($shipment->dmConsignee),
                'notify'            => self::partyLines($shipment->dmNotify, true),
                'available_at'      => self::partyLines($shipment->cfsLocation ?? $shipment->cyLocation, true),
                'release_type'      => strtoupper((string) ($shipment->obl_type ?: 'ORIGINAL BILL')),
                'payment_term'      => strtoupper((string) ($shipment->freight_term ? 'FREIGHT ' . $shipment->freight_term : 'FREIGHT PREPAID')),
                'carrier'           => $shipment->carrier?->name ?? '',
                'reference_no'      => $shipment->file_no ?? '',
                'marks'             => (string) ($shipment->mark ?? ''),
                'description'       => (string) ($shipment->description ?? ''),
                'packages'          => $totalQty > 0 ? self::formatQty($totalQty) . ' PCS' : '',
                'weight'            => number_format($totalWeight, 2) . ' KG',
                'volume'            => number_format($totalVolume, 2) . ' M3',
                'chargeable'        => number_format(max($totalWeight, $totalVolume * 1000), 2),
                'est_delivery'      => self::formatDate($shipment->door_delivery_date ?? $shipment->final_eta ?? $shipment->eta),
                'collected_from'    => $polName,
                'collected_etd'     => self::formatDate($shipment->etd),
                'delivered_to'      => $destName,
                'delivered_eta'     => self::formatDate($shipment->final_eta ?? $shipment->eta),
                'routing'           => [
                    'mode'       => 'SEA',
                    'vessel_col' => 'Vessel / Voyage / IMO (Lloyds)',
                    'vessel_val' => trim(($shipment->vessel?->name ?? '') . ($shipment->voyage ? ' / ' . $shipment->voyage : '')),
                    'load'       => $polName,
                    'disch'      => $podName,
                    'etd'        => self::formatDate($shipment->etd),
                    'eta'        => self::formatDate($shipment->eta),
                    'atd'        => self::formatDate($shipment->atd),
                    'ata'        => self::formatDate($shipment->ata),
                ],
                'show_containers'   => true,
                'containers'        => $containerRows,
                'invoice_to'        => $shipment->dmCustomer?->name ?? $shipment->dmConsignee?->name ?? '',
                'charges'           => $chargeRows,
                'charge_currency'   => $chargeCurrency,
                'charge_total'      => $chargeTotal,
            ];
        }

        return self::wrap($company, $pages, $shipment->file_no ?: ($shipment->mbl_no ?? 'Arrival Notice'));
    }

    public static function fromAirImport(AirImport $shipment, ?int $hblId = null): array
    {
        $shipment->loadMissing([
            'office',
            'carrier',
            'depPort.country',
            'dstPort.country',
            'finalDestination.country',
            'packageUnit',
            'dmCustomer',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.customer',
            'hbls.packageUnit',
            'hbls.deliveryLocation',
            'hbls.charges',
            'charges',
        ]);

        $company = self::resolveCompany($shipment->company_id);
        $targetHbls = $shipment->hbls;
        if ($hblId) {
            $filtered = $targetHbls->where('id', $hblId)->values();
            if ($filtered->isNotEmpty()) {
                $targetHbls = $filtered;
            }
        }

        $pages = [];
        $docTitle = 'Air Freight Arrival Notice';
        $footerTitle = strtoupper((string) ($company?->name ?: 'FREITX')) . ' | AIR FREIGHT ARRIVAL NOTICE';
        $depName = self::formatPort($shipment->depPort);
        $dstName = self::formatPort($shipment->dstPort);
        $destName = self::formatPort($shipment->finalDestination ?? $shipment->dstPort);

        if ($targetHbls->isNotEmpty()) {
            foreach ($targetHbls as $hbl) {
                $shipper = $hbl->shipper ?? $shipment->dmShipper;
                $consignee = $hbl->consignee ?? $shipment->dmConsignee;
                $notify = $hbl->notifyParty ?? $shipment->dmNotify;
                $availableAt = $hbl->deliveryLocation;

                $qty = (float) ($hbl->pkg_qty ?? 0);
                $unit = $hbl->packageUnit?->name ?? $hbl->packageUnit?->code ?? 'PCS';
                $wt = (float) ($hbl->gross_weight_kg ?? $hbl->gross_weight ?? 0);
                $vol = (float) ($hbl->volume_cbm ?? $hbl->volume ?? 0);
                $chg = (float) ($hbl->chargeable_weight_kg ?? $hbl->chargeable_weight ?? $wt);

                $chargeSource = $hbl->charges->isNotEmpty() ? $hbl->charges : $shipment->charges;
                [$chargeRows, $chargeTotal, $chargeCurrency] = self::mapCharges($chargeSource);

                $billToName = $hbl->customer?->name ?? $consignee?->name ?? $shipment->dmCustomer?->name ?? '';

                $pages[] = [
                    'doc_title'         => $docTitle,
                    'footer_title'      => $footerTitle,
                    'hbl_label'         => 'HOUSE AIR WAYBILL',
                    'hbl_no'            => $hbl->hawb_no ?? '',
                    'mbl_label'         => 'MASTER AIR WAYBILL',
                    'mbl_no'            => $shipment->mawb_no ?? '',
                    'consignee_header'  => self::partyLines($consignee),
                    'shipper'           => self::partyLines($shipper),
                    'consignee'         => self::partyLines($consignee),
                    'notify'            => self::partyLines($notify, true),
                    'available_at'      => $availableAt
                        ? self::partyLines($availableAt, true)
                        : ['name' => (string) ($shipment->cy_cfs_loc ?? ''), 'lines' => [], 'phone' => '', 'fax' => ''],
                    'release_type'      => strtoupper((string) ($shipment->awb_type ?: 'EXPRESS / STANDARD')),
                    'payment_term'      => strtoupper((string) ($hbl->freight_term ?: ($shipment->freight_term ?: 'PREPAID'))),
                    'carrier'           => $shipment->carrier?->name ?? '',
                    'reference_no'      => trim((string) ($shipment->entry_no ?: ($shipment->file_no ?? ''))),
                    'marks'             => (string) ($hbl->mark_text ?? ''),
                    'description'       => (string) ($hbl->description_text ?: ($hbl->commodity ?? '')),
                    'packages'          => $qty > 0 ? trim(self::formatQty($qty) . ' ' . strtoupper($unit)) : '',
                    'weight'            => number_format($wt, 2) . ' KG',
                    'volume'            => number_format($vol, 2) . ' M3',
                    'chargeable'        => number_format($chg, 2),
                    'est_delivery'      => self::formatDate($hbl->door_delivered_date ?? $hbl->final_eta ?? $shipment->eta),
                    'collected_from'    => $depName,
                    'collected_etd'     => self::formatDate($shipment->etd),
                    'delivered_to'      => $destName,
                    'delivered_eta'     => self::formatDate($hbl->final_eta ?? $shipment->final_eta ?? $shipment->eta),
                    'routing'           => [
                        'mode'       => 'AIR',
                        'vessel_col' => 'Flight No. / Carrier',
                        'vessel_val' => trim(($shipment->flight_no ?? '') . ($shipment->carrier?->name ? ' / ' . $shipment->carrier->name : '')),
                        'load'       => $depName,
                        'disch'      => $dstName,
                        'etd'        => self::formatDate($shipment->etd),
                        'eta'        => self::formatDate($shipment->eta),
                        'atd'        => self::formatDate($shipment->atd),
                        'ata'        => self::formatDate($shipment->ata),
                    ],
                    'show_containers'   => false,
                    'containers'        => [],
                    'invoice_to'        => $billToName,
                    'charges'           => $chargeRows,
                    'charge_currency'   => $chargeCurrency,
                    'charge_total'      => $chargeTotal,
                ];
            }
        } else {
            $qty = (float) ($shipment->pkg_qty ?? 0);
            $unit = $shipment->packageUnit?->name ?? $shipment->packageUnit?->code ?? 'PCS';
            $wt = (float) ($shipment->gross_weight_kg ?? $shipment->gross_weight ?? 0);
            $vol = (float) ($shipment->volume_cbm ?? $shipment->volume ?? 0);
            $chg = (float) ($shipment->chargeable_weight_kg ?? $shipment->chargeable_weight ?? $wt);
            [$chargeRows, $chargeTotal, $chargeCurrency] = self::mapCharges($shipment->charges);

            $pages[] = [
                'doc_title'         => $docTitle,
                'footer_title'      => $footerTitle,
                'hbl_label'         => 'HOUSE AIR WAYBILL',
                'hbl_no'            => $shipment->sub_bl_no ?? '',
                'mbl_label'         => 'MASTER AIR WAYBILL',
                'mbl_no'            => $shipment->mawb_no ?? '',
                'consignee_header'  => self::partyLines($shipment->dmConsignee),
                'shipper'           => self::partyLines($shipment->dmShipper),
                'consignee'         => self::partyLines($shipment->dmConsignee),
                'notify'            => self::partyLines($shipment->dmNotify, true),
                'available_at'      => ['name' => (string) ($shipment->cy_cfs_loc ?? ''), 'lines' => [], 'phone' => '', 'fax' => ''],
                'release_type'      => strtoupper((string) ($shipment->awb_type ?: 'EXPRESS / STANDARD')),
                'payment_term'      => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                'carrier'           => $shipment->carrier?->name ?? '',
                'reference_no'      => $shipment->file_no ?? '',
                'marks'             => '',
                'description'       => '',
                'packages'          => $qty > 0 ? trim(self::formatQty($qty) . ' ' . strtoupper($unit)) : '',
                'weight'            => number_format($wt, 2) . ' KG',
                'volume'            => number_format($vol, 2) . ' M3',
                'chargeable'        => number_format($chg, 2),
                'est_delivery'      => self::formatDate($shipment->door_delivered_date ?? $shipment->final_eta ?? $shipment->eta),
                'collected_from'    => $depName,
                'collected_etd'     => self::formatDate($shipment->etd),
                'delivered_to'      => $destName,
                'delivered_eta'     => self::formatDate($shipment->final_eta ?? $shipment->eta),
                'routing'           => [
                    'mode'       => 'AIR',
                    'vessel_col' => 'Flight No. / Carrier',
                    'vessel_val' => trim(($shipment->flight_no ?? '') . ($shipment->carrier?->name ? ' / ' . $shipment->carrier->name : '')),
                    'load'       => $depName,
                    'disch'      => $dstName,
                    'etd'        => self::formatDate($shipment->etd),
                    'eta'        => self::formatDate($shipment->eta),
                    'atd'        => self::formatDate($shipment->atd),
                    'ata'        => self::formatDate($shipment->ata),
                ],
                'show_containers'   => false,
                'containers'        => [],
                'invoice_to'        => $shipment->dmCustomer?->name ?? $shipment->dmConsignee?->name ?? '',
                'charges'           => $chargeRows,
                'charge_currency'   => $chargeCurrency,
                'charge_total'      => $chargeTotal,
            ];
        }

        return self::wrap($company, $pages, $shipment->file_no ?: ($shipment->mawb_no ?? 'Arrival Notice'));
    }

    protected static function wrap(?Company $company, array $pages, string $ref): array
    {
        $tz = $company?->timezone ?: config('app.timezone', 'UTC');
        $user = Auth::user();
        $addressLines = [];
        if (!empty($company?->address)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $company->address) as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $addressLines[] = $trimmed;
                }
            }
        }

        return [
            'ref'             => $ref,
            'company_name'    => $company?->name ?: 'FREITX',
            'company_legal'   => $company?->legal_name ?: ($company?->name ?: 'FREITX LOGISTICS'),
            'company_address' => $addressLines,
            'company_phone'   => $company?->phone ?? '',
            'company_email'   => $company?->email ?? '',
            'printed_by'      => strtoupper((string) ($user?->name ?: 'SYSTEM')),
            'printed_at'      => strtoupper(Carbon::now($tz)->format('d-M-y H:i')),
            'pages'           => $pages,
        ];
    }

    protected static function mapCharges($charges): array
    {
        $rows = [];
        $total = 0.0;
        $currency = 'USD';

        foreach ($charges as $ch) {
            $type = strtoupper((string) ($ch->type ?? 'AR'));
            if ($type === 'AP') {
                continue;
            }
            $amt = (float) ($ch->amount ?? $ch->total_amount ?? $ch->ar_amount ?? 0);
            $cur = strtoupper((string) ($ch->currency_code ?? ($ch->currency?->code ?? 'USD')));
            $currency = $cur ?: $currency;
            $desc = (string) ($ch->description ?? $ch->billing_code_name ?? $ch->charge_code ?? 'FREIGHT CHARGE');
            $rows[] = [
                'description' => strtoupper($desc),
                'currency'    => $cur,
                'amount'      => $amt,
            ];
            $total += $amt;
        }

        return [$rows, $total, $currency];
    }

    protected static function partyLines($partner, bool $includeContact = false): array
    {
        if (!$partner) {
            return ['name' => '', 'lines' => [], 'phone' => '', 'fax' => ''];
        }

        $lines = [];
        if (!empty($partner->address)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $partner->address) as $l) {
                $t = trim($l);
                if ($t !== '') {
                    $lines[] = $t;
                }
            }
        }
        $cityState = trim(implode(', ', array_filter([
            $partner->city ?? '',
            $partner->state ?? '',
            $partner->postal_code ?? '',
        ])));
        if ($cityState !== '') {
            $lines[] = $cityState;
        }
        if (!empty($partner->country)) {
            $lines[] = is_object($partner->country) ? ($partner->country->name ?? '') : (string) $partner->country;
        }

        return [
            'name'  => (string) ($partner->name ?? ''),
            'lines' => array_filter($lines),
            'phone' => $includeContact ? (string) ($partner->phone ?? '') : '',
            'fax'   => $includeContact ? (string) ($partner->fax ?? '') : '',
        ];
    }

    protected static function resolveCompany(?int $companyId): ?Company
    {
        return $companyId ? Company::find($companyId) : null;
    }

    protected static function formatPort($port): string
    {
        if (!$port) {
            return '';
        }
        $parts = [];
        $name = trim((string) ($port->name ?? ''));
        $country = trim((string) ($port->country?->name ?? ''));
        if ($name !== '') {
            $parts[] = strtoupper($name);
        }
        if ($country !== '') {
            $parts[] = strtoupper($country);
        }
        return implode(', ', $parts);
    }

    protected static function formatDate($date): string
    {
        if (empty($date)) {
            return '';
        }
        try {
            return strtoupper(Carbon::parse($date)->format('d-M-Y'));
        } catch (\Throwable $e) {
            return (string) $date;
        }
    }

    protected static function formatQty(float $qty): string
    {
        return floor($qty) == $qty ? number_format($qty, 0) : number_format($qty, 2);
    }
}
