<?php

namespace App\Services;

use App\Models\AirExport;
use App\Models\Company;
use App\Models\OceanExport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class ShippingAdviceBuilder
{
    public const KG_TO_LB = 2.20462;
    public const CBM_TO_CFT = 35.3146667;

    public static function fromOceanExport(OceanExport $shipment, ?int $hblId = null): array
    {
        $shipment->loadMissing([
            'office',
            'vessel',
            'carrier',
            'portOfLoading.country',
            'portOfDischarge.country',
            'placeOfReceipt.country',
            'placeOfDelivery.country',
            'finalDestination.country',
            'overseaAgent',
            'forwardingAgent',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'containers',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.customer',
            'hbls.placeOfReceipt.country',
            'hbls.placeOfLoading.country',
            'hbls.placeOfDischarge.country',
            'hbls.placeOfDelivery.country',
            'hbls.finalDestination.country',
            'hbls.containers',
            'hbls.commodities',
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
        $toParty = self::formatParty($shipment->overseaAgent ?? $shipment->forwardingAgent);

        if ($targetHbls->isNotEmpty()) {
            foreach ($targetHbls as $hbl) {
                $containers = $hbl->containers->isNotEmpty() ? $hbl->containers : $shipment->containers;
                $qty = 0.0;
                $unit = '';
                $kgs = 0.0;
                $cbm = 0.0;
                $cntNos = [];

                foreach ($containers as $cnt) {
                    $cNo = trim((string) ($cnt->container_no ?? ''));
                    if ($cNo !== '') {
                        $seal = trim((string) ($cnt->seal_no ?? ''));
                        $cntNos[] = $seal !== '' ? "{$cNo} / {$seal}" : $cNo;
                    }
                    $pQty = (float) ($cnt->pivot->pkg_qty ?? 0);
                    $pKgs = (float) ($cnt->pivot->weight_kg ?? 0);
                    $pCbm = (float) ($cnt->pivot->measure_cbm ?? 0);
                    $qty += $pQty > 0 ? $pQty : (float) ($cnt->pkg_qty ?? 0);
                    $kgs += $pKgs > 0 ? $pKgs : (float) ($cnt->weight_kg ?? 0);
                    $cbm += $pCbm > 0 ? $pCbm : (float) ($cnt->measure_cbm ?? 0);
                    if ($unit === '' && !empty($cnt->pivot->pkg_unit)) {
                        $unit = (string) $cnt->pivot->pkg_unit;
                    }
                }

                if ($qty == 0 && $hbl->commodities->isNotEmpty()) {
                    foreach ($hbl->commodities as $comm) {
                        $qty += (float) ($comm->pkg_qty ?? $comm->qty ?? 0);
                        $kgs += (float) ($comm->weight_kg ?? $comm->gross_weight ?? 0);
                        $cbm += (float) ($comm->measure_cbm ?? $comm->volume ?? 0);
                        if ($unit === '' && !empty($comm->pkg_unit)) {
                            $unit = (string) $comm->pkg_unit;
                        }
                    }
                }

                $lbs = $kgs > 0 ? $kgs * self::KG_TO_LB : 0.0;
                $cft = $cbm > 0 ? $cbm * self::CBM_TO_CFT : 0.0;

                $vesselVoy = trim(($hbl->vessel_name ?: ($shipment->vessel?->name ?? '')) . ' / ' . ($hbl->voyage_no ?: ($shipment->voyage ?? '')));

                $pages[] = [
                    'reference_no'      => $shipment->file_no ?? '',
                    'mbl_label'         => 'MB/L NO.',
                    'mbl_no'            => $shipment->mbl_no ?? '',
                    'hbl_label'         => 'HB/L NO.',
                    'hbl_no'            => $hbl->hbl_no ?? '',
                    'vessel_label'      => 'VESSEL / VOYAGE NO.',
                    'vessel_voyage'     => $vesselVoy,
                    'to'                => $toParty,
                    'shipper'           => self::formatParty($hbl->shipper ?? $shipment->dmShipper),
                    'consignee'         => self::formatParty($hbl->consignee ?? $shipment->dmConsignee),
                    'notify'            => self::formatParty($hbl->notifyParty ?? $shipment->dmNotify),
                    'place_of_receipt'  => self::formatPort($hbl->placeOfReceipt ?? $shipment->placeOfReceipt),
                    'port_of_loading'   => self::formatPort($hbl->placeOfLoading ?? $shipment->portOfLoading),
                    'etd'               => self::formatDate($shipment->etd),
                    'port_of_discharge' => self::formatPort($hbl->placeOfDischarge ?? $shipment->portOfDischarge),
                    'place_of_delivery' => self::formatPort($hbl->placeOfDelivery ?? $shipment->placeOfDelivery),
                    'eta'               => self::formatDate($shipment->eta),
                    'final_destination' => self::formatPort($hbl->finalDestination ?? $shipment->finalDestination),
                    'terms'             => strtoupper((string) ($hbl->freight_term ?: ($shipment->freight_term ?: 'PREPAID'))),
                    'container_label'   => 'CONTAINER NO.',
                    'container_no'      => implode(', ', $cntNos),
                    'packages'          => self::formatQty($qty) . ' ' . strtoupper($unit !== '' ? $unit : 'CARTON(S)'),
                    'weight'            => number_format($kgs, 2) . ' KGS  /  ' . number_format($lbs, 2) . ' LBS',
                    'measurement'       => number_format($cbm, 2) . ' CBM  /  ' . number_format($cft, 2) . ' CFT',
                    'remarks'           => (string) ($hbl->hbl_remark ?: ($shipment->internal_remark ?? '')),
                ];
            }
        } else {
            $qty = (float) $shipment->containers->sum(fn ($c) => (float) ($c->pkg_qty ?? 0));
            $kgs = (float) $shipment->containers->sum(fn ($c) => (float) ($c->weight_kg ?? 0));
            $lbs = (float) $shipment->containers->sum(fn ($c) => (float) ($c->weight_lb ?? 0));
            if ($lbs <= 0 && $kgs > 0) {
                $lbs = $kgs * self::KG_TO_LB;
            }
            $cbm = (float) $shipment->containers->sum(fn ($c) => (float) ($c->measure_cbm ?? 0));
            $cft = (float) $shipment->containers->sum(fn ($c) => (float) ($c->measure_cft ?? 0));
            if ($cft <= 0 && $cbm > 0) {
                $cft = $cbm * self::CBM_TO_CFT;
            }
            $cntNos = $shipment->containers->map(function ($c) {
                $n = trim((string) ($c->container_no ?? ''));
                $s = trim((string) ($c->seal_no ?? ''));
                return $n !== '' ? ($s !== '' ? "{$n} / {$s}" : $n) : '';
            })->filter()->values()->toArray();

            $pages[] = [
                'reference_no'      => $shipment->file_no ?? '',
                'mbl_label'         => 'MB/L NO.',
                'mbl_no'            => $shipment->mbl_no ?? '',
                'hbl_label'         => 'HB/L NO.',
                'hbl_no'            => $shipment->sub_bl_no ?? '',
                'vessel_label'      => 'VESSEL / VOYAGE NO.',
                'vessel_voyage'     => trim(($shipment->vessel?->name ?? '') . ' / ' . ($shipment->voyage ?? '')),
                'to'                => $toParty,
                'shipper'           => self::formatParty($shipment->dmShipper),
                'consignee'         => self::formatParty($shipment->dmConsignee),
                'notify'            => self::formatParty($shipment->dmNotify),
                'place_of_receipt'  => self::formatPort($shipment->placeOfReceipt),
                'port_of_loading'   => self::formatPort($shipment->portOfLoading),
                'etd'               => self::formatDate($shipment->etd),
                'port_of_discharge' => self::formatPort($shipment->portOfDischarge),
                'place_of_delivery' => self::formatPort($shipment->placeOfDelivery),
                'eta'               => self::formatDate($shipment->eta),
                'final_destination' => self::formatPort($shipment->finalDestination),
                'terms'             => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                'container_label'   => 'CONTAINER NO.',
                'container_no'      => implode(', ', $cntNos),
                'packages'          => self::formatQty($qty) . ' CARTON(S)',
                'weight'            => number_format($kgs, 2) . ' KGS  /  ' . number_format($lbs, 2) . ' LBS',
                'measurement'       => number_format($cbm, 2) . ' CBM  /  ' . number_format($cft, 2) . ' CFT',
                'remarks'           => (string) ($shipment->internal_remark ?? ''),
            ];
        }

        return self::wrap($company, $pages, $shipment->file_no ?: ($shipment->mbl_no ?? 'Shipping Advice'));
    }

    public static function fromAirExport(AirExport $shipment, ?int $hblId = null): array
    {
        $shipment->loadMissing([
            'office',
            'carrier',
            'depPort.country',
            'dstPort.country',
            'packageUnit',
            'overseaAgent',
            'forwardingAgent',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'shipper',
            'consignee',
            'notifyParty',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.packageUnit',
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
        $toParty = self::formatParty($shipment->overseaAgent ?? $shipment->forwardingAgent);
        $flightCarrier = trim(($shipment->flight_no ?? '') . ' / ' . ($shipment->carrier?->name ?? ''));
        $depName = self::formatPort($shipment->depPort);
        $dstName = self::formatPort($shipment->dstPort);

        if ($targetHbls->isNotEmpty()) {
            foreach ($targetHbls as $hbl) {
                $qty = (float) ($hbl->pkg_qty ?? 0);
                $unit = $hbl->packageUnit?->name ?? $hbl->packageUnit?->code ?? 'PCS';
                $kgs = (float) ($hbl->gross_weight ?? 0);
                $lbs = $kgs > 0 ? $kgs * self::KG_TO_LB : 0.0;
                $cbm = (float) ($hbl->volume ?? 0);
                $cft = $cbm > 0 ? $cbm * self::CBM_TO_CFT : 0.0;

                $pages[] = [
                    'reference_no'      => $shipment->file_no ?? '',
                    'mbl_label'         => 'MAWB NO.',
                    'mbl_no'            => $shipment->mawb_no ?? '',
                    'hbl_label'         => 'HAWB NO.',
                    'hbl_no'            => $hbl->hawb_no ?? '',
                    'vessel_label'      => 'FLIGHT / CARRIER',
                    'vessel_voyage'     => $flightCarrier,
                    'to'                => $toParty,
                    'shipper'           => self::formatParty($hbl->shipper ?? $shipment->dmShipper ?? $shipment->shipper),
                    'consignee'         => self::formatParty($hbl->consignee ?? $shipment->dmConsignee ?? $shipment->consignee),
                    'notify'            => self::formatParty($hbl->notifyParty ?? $shipment->dmNotify ?? $shipment->notifyParty),
                    'place_of_receipt'  => (string) ($hbl->cargo_pickup ?? ''),
                    'port_of_loading'   => (string) ($hbl->departure ?: $depName),
                    'etd'               => self::formatDate($shipment->etd),
                    'port_of_discharge' => (string) ($hbl->destination ?: $dstName),
                    'place_of_delivery' => (string) ($hbl->delivery_to ?? ''),
                    'eta'               => self::formatDate($hbl->feta ?? $shipment->eta),
                    'final_destination' => (string) ($hbl->delivery_to ?: $dstName),
                    'terms'             => strtoupper((string) ($hbl->freight_term ?: ($shipment->freight_term ?: 'PREPAID'))),
                    'container_label'   => 'COMMODITY',
                    'container_no'      => (string) ($hbl->commodity ?? ''),
                    'packages'          => self::formatQty($qty) . ' ' . strtoupper($unit),
                    'weight'            => number_format($kgs, 2) . ' KGS  /  ' . number_format($lbs, 2) . ' LBS',
                    'measurement'       => number_format($cbm, 2) . ' CBM  /  ' . number_format($cft, 2) . ' CFT',
                    'remarks'           => (string) ($hbl->hbl_remark ?: ($hbl->remark ?: ($shipment->internal_remark ?? ''))),
                ];
            }
        } else {
            $qty = (float) ($shipment->pkg_qty ?? 0);
            $unit = $shipment->packageUnit?->name ?? $shipment->packageUnit?->code ?? 'PCS';
            $kgs = (float) ($shipment->gross_weight ?? 0);
            $lbs = $kgs > 0 ? $kgs * self::KG_TO_LB : 0.0;
            $cbm = (float) ($shipment->volume ?? 0);
            $cft = $cbm > 0 ? $cbm * self::CBM_TO_CFT : 0.0;

            $pages[] = [
                'reference_no'      => $shipment->file_no ?? '',
                'mbl_label'         => 'MAWB NO.',
                'mbl_no'            => $shipment->mawb_no ?? '',
                'hbl_label'         => 'HAWB NO.',
                'hbl_no'            => '',
                'vessel_label'      => 'FLIGHT / CARRIER',
                'vessel_voyage'     => $flightCarrier,
                'to'                => $toParty,
                'shipper'           => self::formatParty($shipment->dmShipper ?? $shipment->shipper),
                'consignee'         => self::formatParty($shipment->dmConsignee ?? $shipment->consignee),
                'notify'            => self::formatParty($shipment->dmNotify ?? $shipment->notifyParty),
                'place_of_receipt'  => '',
                'port_of_loading'   => $depName,
                'etd'               => self::formatDate($shipment->etd),
                'port_of_discharge' => $dstName,
                'place_of_delivery' => '',
                'eta'               => self::formatDate($shipment->eta),
                'final_destination' => $dstName,
                'terms'             => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                'container_label'   => 'REFERENCE NO.',
                'container_no'      => (string) ($shipment->reference_no ?? ''),
                'packages'          => self::formatQty($qty) . ' ' . strtoupper($unit),
                'weight'            => number_format($kgs, 2) . ' KGS  /  ' . number_format($lbs, 2) . ' LBS',
                'measurement'       => number_format($cbm, 2) . ' CBM  /  ' . number_format($cft, 2) . ' CFT',
                'remarks'           => (string) ($shipment->internal_remark ?? ''),
            ];
        }

        return self::wrap($company, $pages, $shipment->file_no ?: ($shipment->mawb_no ?? 'Shipping Advice'));
    }

    protected static function wrap(?Company $company, array $pages, string $ref): array
    {
        $tz = $company?->timezone ?: config('app.timezone', 'UTC');
        $user = Auth::user();
        $now = Carbon::now($tz);

        $addressLines = [];
        if (!empty($company?->address)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $company->address) as $line) {
                $t = trim($line);
                if ($t !== '') {
                    $addressLines[] = $t;
                }
            }
        }

        return [
            'ref'             => $ref,
            'company_name'    => $company?->name ?: 'FreitX',
            'company_address' => $addressLines,
            'company_phone'   => $company?->phone ?? '',
            'company_email'   => $company?->email ?? '',
            'prepared_by'     => strtoupper((string) ($user?->name ?: 'SYSTEM')),
            'date'            => $now->format('m-d-Y'),
            'prepared_at'     => $now->format('m-d-Y H:i') . ' (' . $now->format('T') . ')',
            'pages'           => $pages,
        ];
    }

    protected static function formatParty($partner): string
    {
        return $partner ? strtoupper((string) ($partner->name ?? '')) : '';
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
            return Carbon::parse($date)->format('m-d-Y');
        } catch (\Throwable $e) {
            return (string) $date;
        }
    }

    protected static function formatQty(float $qty): string
    {
        return floor($qty) == $qty ? number_format($qty, 0) : number_format($qty, 2);
    }
}
