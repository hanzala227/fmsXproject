<?php

namespace App\Services;

use App\Models\AirImport;
use App\Models\Company;
use App\Models\OceanExport;
use App\Models\OceanImport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class CargoManifestBuilder
{
    public const KG_TO_LB = 2.20462;
    public const CBM_TO_CFT = 35.3146667;

    public static function fromOceanImport(OceanImport $shipment): array
    {
        $shipment->loadMissing([
            'office',
            'vessel',
            'portOfLoading.country',
            'portOfDischarge.country',
            'placeOfDelivery.country',
            'finalDestination.country',
            'cyLocation',
            'cfsLocation',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.containers',
            'hbls.commodities',
            'hbls.oceanImportCharges',
            'hbls.charges',
            'containers',
            'charges',
        ]);

        $company = self::resolveCompany($shipment->company_id);
        $defaultFdest = self::formatPort($shipment->finalDestination ?? $shipment->placeOfDelivery ?? $shipment->portOfDischarge);
        $defaultFeta = self::formatDate($shipment->final_eta ?? $shipment->eta);
        $pickupLoc = $shipment->cyLocation?->name ?? $shipment->cfsLocation?->name ?? '';
        $pickupEta = self::formatDate($shipment->available_date ?? $shipment->eta);

        $rows = [];
        $hbls = $shipment->hbls;

        if ($hbls->isNotEmpty()) {
            foreach ($hbls as $index => $hbl) {
                $qty = 0;
                $unit = '';
                $kgs = 0.0;
                $cbm = 0.0;

                if ($hbl->containers->isNotEmpty()) {
                    foreach ($hbl->containers as $cnt) {
                        $pivotQty = (float) ($cnt->pivot->pkg_qty ?? 0);
                        $pivotKgs = (float) ($cnt->pivot->weight_kg ?? 0);
                        $pivotCbm = (float) ($cnt->pivot->measure_cbm ?? 0);

                        $qty += $pivotQty > 0 ? $pivotQty : (float) ($cnt->pkg_qty ?? 0);
                        $kgs += $pivotKgs > 0 ? $pivotKgs : (float) ($cnt->weight_kg ?? 0);
                        $cbm += $pivotCbm > 0 ? $pivotCbm : (float) ($cnt->measure_cbm ?? 0);

                        if ($unit === '' && !empty($cnt->pivot->pkg_unit)) {
                            $unit = (string) $cnt->pivot->pkg_unit;
                        }
                    }
                } elseif ($hbl->commodities->isNotEmpty()) {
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

                $hblAmount = 0.0;
                if ($hbl->oceanImportCharges->isNotEmpty()) {
                    $hblAmount = (float) $hbl->oceanImportCharges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));
                } elseif ($hbl->charges->isNotEmpty()) {
                    $hblAmount = (float) $hbl->charges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));
                }

                $commodityParts = [];
                if ($qty > 0 || $unit !== '') {
                    $commodityParts[] = trim(self::formatQty($qty) . ' ' . strtoupper($unit !== '' ? $unit : 'PCS'));
                }
                if (!empty($hbl->hbl_description)) {
                    $descFirst = trim(strtok((string) $hbl->hbl_description, "\r\n"));
                    if ($descFirst !== '' && $qty == 0 && $unit === '') {
                        $commodityParts[] = $descFirst;
                    }
                }

                $rows[] = [
                    'no'            => $index + 1,
                    'hbl_no'        => trim((string) ($hbl->hbl_no ?? '')),
                    'shipper'       => $hbl->shipper?->name ?? '',
                    'consignee'     => $hbl->consignee?->name ?? '',
                    'notify'        => $hbl->notifyParty?->name ?? '',
                    'f_destination' => $defaultFdest,
                    'f_eta'         => $defaultFeta,
                    'commodity_pkg' => implode(' ', $commodityParts),
                    'has_metrics'   => ($qty > 0 || $kgs > 0 || $cbm > 0 || $unit !== ''),
                    'pcs'           => $qty,
                    'kgs'           => $kgs,
                    'lbs'           => $lbs,
                    'cbm'           => $cbm,
                    'cft'           => $cft,
                    'term'          => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                    'amount'        => $hblAmount,
                ];
            }
        } else {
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
            $qty = (float) $shipment->containers->sum(fn ($c) => (float) ($c->pkg_qty ?? 0));
            $amount = (float) $shipment->charges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));

            $rows[] = [
                'no'            => 1,
                'hbl_no'        => trim((string) ($shipment->sub_bl_no ?? '')),
                'shipper'       => $shipment->dmShipper?->name ?? '',
                'consignee'     => $shipment->dmConsignee?->name ?? '',
                'notify'        => $shipment->dmNotify?->name ?? '',
                'f_destination' => $defaultFdest,
                'f_eta'         => $defaultFeta,
                'commodity_pkg' => $qty > 0 ? self::formatQty($qty) . ' PCS' : '',
                'has_metrics'   => ($qty > 0 || $kgs > 0 || $cbm > 0),
                'pcs'           => $qty,
                'kgs'           => $kgs,
                'lbs'           => $lbs,
                'cbm'           => $cbm,
                'cft'           => $cft,
                'term'          => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                'amount'        => $amount,
            ];
        }

        return self::assemble($company, [
            'title'          => 'CARGO MANIFEST',
            'master_label'   => 'MASTER B/L',
            'master_no'      => $shipment->mbl_no ?? '',
            'file_no'        => $shipment->file_no ?? '',
            'hbl_col_label'  => 'H B/L NO.',
            'hbl_unit_label' => 'H B/L(s)',
            'meta_row_1'     => [
                ['label' => 'VESSEL', 'value' => $shipment->vessel?->name ?? ''],
                ['label' => 'VOYAGE', 'value' => $shipment->voyage ?? ''],
                ['label' => 'P.O.L',  'value' => self::formatPort($shipment->portOfLoading)],
                ['label' => 'ETD',    'value' => self::formatDate($shipment->etd)],
            ],
            'meta_row_2'     => [
                ['label' => 'P.O.D',           'value' => self::formatPort($shipment->portOfDischarge)],
                ['label' => 'ETA',             'value' => self::formatDate($shipment->eta)],
                ['label' => 'PICKUP LOCATION', 'value' => $pickupLoc],
                ['label' => 'PICKUP ETA',      'value' => $pickupEta],
            ],
            'rows'           => $rows,
        ]);
    }

    public static function fromOceanExport(OceanExport $shipment): array
    {
        $shipment->loadMissing([
            'office',
            'vessel',
            'portOfLoading.country',
            'portOfDischarge.country',
            'placeOfDelivery.country',
            'finalDestination.country',
            'placeOfReceipt.country',
            'cyLocation',
            'cfsLocation',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.finalDestination.country',
            'hbls.placeOfDelivery.country',
            'hbls.placeOfDischarge.country',
            'hbls.containers',
            'hbls.commodities',
            'hbls.charges',
            'containers',
            'charges',
        ]);

        $company = self::resolveCompany($shipment->company_id);
        $defaultFdest = self::formatPort($shipment->finalDestination ?? $shipment->placeOfDelivery ?? $shipment->portOfDischarge);
        $defaultFeta = self::formatDate($shipment->final_eta ?? $shipment->eta);
        $pickupLoc = $shipment->cyLocation?->name ?? $shipment->cfsLocation?->name ?? self::formatPort($shipment->placeOfReceipt);
        $pickupEta = self::formatDate($shipment->receipt_etd ?? $shipment->etd);

        $rows = [];
        $hbls = $shipment->hbls;

        if ($hbls->isNotEmpty()) {
            foreach ($hbls as $index => $hbl) {
                $qty = 0;
                $unit = '';
                $kgs = 0.0;
                $cbm = 0.0;

                if ($hbl->containers->isNotEmpty()) {
                    foreach ($hbl->containers as $cnt) {
                        $pivotQty = (float) ($cnt->pivot->pkg_qty ?? 0);
                        $pivotKgs = (float) ($cnt->pivot->weight_kg ?? 0);
                        $pivotCbm = (float) ($cnt->pivot->measure_cbm ?? 0);

                        $qty += $pivotQty > 0 ? $pivotQty : (float) ($cnt->pkg_qty ?? 0);
                        $kgs += $pivotKgs > 0 ? $pivotKgs : (float) ($cnt->weight_kg ?? 0);
                        $cbm += $pivotCbm > 0 ? $pivotCbm : (float) ($cnt->measure_cbm ?? 0);

                        if ($unit === '' && !empty($cnt->pivot->pkg_unit)) {
                            $unit = (string) $cnt->pivot->pkg_unit;
                        }
                    }
                } elseif ($hbl->commodities->isNotEmpty()) {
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
                $hblAmount = (float) $hbl->charges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));
                $fdest = self::formatPort($hbl->finalDestination ?? $hbl->placeOfDelivery ?? $hbl->placeOfDischarge) ?: $defaultFdest;

                $commodityParts = [];
                if ($qty > 0 || $unit !== '') {
                    $commodityParts[] = trim(self::formatQty($qty) . ' ' . strtoupper($unit !== '' ? $unit : 'PCS'));
                }
                if (!empty($hbl->hbl_description) && $qty == 0 && $unit === '') {
                    $commodityParts[] = trim(strtok((string) $hbl->hbl_description, "\r\n"));
                }

                $rows[] = [
                    'no'            => $index + 1,
                    'hbl_no'        => trim((string) ($hbl->hbl_no ?? '')),
                    'shipper'       => $hbl->shipper?->name ?? '',
                    'consignee'     => $hbl->consignee?->name ?? '',
                    'notify'        => $hbl->notifyParty?->name ?? '',
                    'f_destination' => $fdest,
                    'f_eta'         => $defaultFeta,
                    'commodity_pkg' => implode(' ', $commodityParts),
                    'has_metrics'   => ($qty > 0 || $kgs > 0 || $cbm > 0 || $unit !== ''),
                    'pcs'           => $qty,
                    'kgs'           => $kgs,
                    'lbs'           => $lbs,
                    'cbm'           => $cbm,
                    'cft'           => $cft,
                    'term'          => strtoupper((string) ($hbl->freight_term ?: ($shipment->freight_term ?: 'PREPAID'))),
                    'amount'        => $hblAmount,
                ];
            }
        } else {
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
            $qty = (float) $shipment->containers->sum(fn ($c) => (float) ($c->pkg_qty ?? 0));
            $amount = (float) $shipment->charges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));

            $rows[] = [
                'no'            => 1,
                'hbl_no'        => trim((string) ($shipment->sub_bl_no ?? '')),
                'shipper'       => $shipment->dmShipper?->name ?? '',
                'consignee'     => $shipment->dmConsignee?->name ?? '',
                'notify'        => $shipment->dmNotify?->name ?? '',
                'f_destination' => $defaultFdest,
                'f_eta'         => $defaultFeta,
                'commodity_pkg' => $qty > 0 ? self::formatQty($qty) . ' PCS' : '',
                'has_metrics'   => ($qty > 0 || $kgs > 0 || $cbm > 0),
                'pcs'           => $qty,
                'kgs'           => $kgs,
                'lbs'           => $lbs,
                'cbm'           => $cbm,
                'cft'           => $cft,
                'term'          => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                'amount'        => $amount,
            ];
        }

        return self::assemble($company, [
            'title'          => 'CARGO MANIFEST',
            'master_label'   => 'MASTER B/L',
            'master_no'      => $shipment->mbl_no ?? '',
            'file_no'        => $shipment->file_no ?? '',
            'hbl_col_label'  => 'H B/L NO.',
            'hbl_unit_label' => 'H B/L(s)',
            'meta_row_1'     => [
                ['label' => 'VESSEL', 'value' => $shipment->vessel?->name ?? ''],
                ['label' => 'VOYAGE', 'value' => $shipment->voyage ?? ''],
                ['label' => 'P.O.L',  'value' => self::formatPort($shipment->portOfLoading)],
                ['label' => 'ETD',    'value' => self::formatDate($shipment->etd)],
            ],
            'meta_row_2'     => [
                ['label' => 'P.O.D',           'value' => self::formatPort($shipment->portOfDischarge)],
                ['label' => 'ETA',             'value' => self::formatDate($shipment->eta)],
                ['label' => 'PICKUP LOCATION', 'value' => $pickupLoc],
                ['label' => 'PICKUP ETA',      'value' => $pickupEta],
            ],
            'rows'           => $rows,
        ]);
    }

    public static function fromAirImport(AirImport $shipment): array
    {
        $shipment->loadMissing([
            'office',
            'carrier',
            'depPort.country',
            'dstPort.country',
            'finalDestination.country',
            'packageUnit',
            'dmShipper',
            'dmConsignee',
            'dmNotify',
            'hbls.shipper',
            'hbls.consignee',
            'hbls.notifyParty',
            'hbls.packageUnit',
            'hbls.deliveryLocation',
            'hbls.charges',
            'charges',
        ]);

        $company = self::resolveCompany($shipment->company_id);
        $defaultFdest = self::formatPort($shipment->finalDestination ?? $shipment->dstPort);
        $defaultFeta = self::formatDate($shipment->final_eta ?? $shipment->eta);
        $pickupLoc = (string) ($shipment->cy_cfs_loc ?? '');
        $pickupEta = self::formatDate($shipment->available_date ?? $shipment->eta);

        $rows = [];
        $hbls = $shipment->hbls;

        if ($hbls->isNotEmpty()) {
            foreach ($hbls as $index => $hbl) {
                $qty = (float) ($hbl->pkg_qty ?? 0);
                $unit = $hbl->packageUnit?->name ?? $hbl->packageUnit?->code ?? '';
                $kgs = (float) ($hbl->gross_weight_kg ?? $hbl->gross_weight ?? 0);
                $lbs = (float) ($hbl->gross_weight_lb ?? ($kgs > 0 ? $kgs * self::KG_TO_LB : 0));
                $cbm = (float) ($hbl->volume_cbm ?? $hbl->volume ?? 0);
                $cft = $cbm > 0 ? $cbm * self::CBM_TO_CFT : 0.0;
                $amount = (float) $hbl->charges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));

                $commodityParts = [];
                if ($qty > 0 || $unit !== '') {
                    $commodityParts[] = trim(self::formatQty($qty) . ' ' . strtoupper($unit !== '' ? $unit : 'PCS'));
                }
                if (!empty($hbl->commodity) && $qty == 0 && $unit === '') {
                    $commodityParts[] = (string) $hbl->commodity;
                }

                $rows[] = [
                    'no'            => $index + 1,
                    'hbl_no'        => trim((string) ($hbl->hawb_no ?? '')),
                    'shipper'       => $hbl->shipper?->name ?? '',
                    'consignee'     => $hbl->consignee?->name ?? '',
                    'notify'        => $hbl->notifyParty?->name ?? '',
                    'f_destination' => $hbl->deliveryLocation?->name ?? $defaultFdest,
                    'f_eta'         => self::formatDate($hbl->final_eta) ?: $defaultFeta,
                    'commodity_pkg' => implode(' ', $commodityParts),
                    'has_metrics'   => ($qty > 0 || $kgs > 0 || $cbm > 0 || $unit !== ''),
                    'pcs'           => $qty,
                    'kgs'           => $kgs,
                    'lbs'           => $lbs,
                    'cbm'           => $cbm,
                    'cft'           => $cft,
                    'term'          => strtoupper((string) ($hbl->freight_term ?: ($shipment->freight_term ?: 'PREPAID'))),
                    'amount'        => $amount,
                ];
            }
        } else {
            $qty = (float) ($shipment->pkg_qty ?? 0);
            $unit = $shipment->packageUnit?->name ?? $shipment->packageUnit?->code ?? 'PCS';
            $kgs = (float) ($shipment->gross_weight_kg ?? $shipment->gross_weight ?? 0);
            $lbs = (float) ($shipment->gross_weight_lb ?? ($kgs > 0 ? $kgs * self::KG_TO_LB : 0));
            $cbm = (float) ($shipment->volume_cbm ?? $shipment->volume ?? 0);
            $cft = $cbm > 0 ? $cbm * self::CBM_TO_CFT : 0.0;
            $amount = (float) $shipment->charges->sum(fn ($c) => (float) ($c->amount ?? $c->total_amount ?? 0));

            $rows[] = [
                'no'            => 1,
                'hbl_no'        => trim((string) ($shipment->sub_bl_no ?? '')),
                'shipper'       => $shipment->dmShipper?->name ?? '',
                'consignee'     => $shipment->dmConsignee?->name ?? '',
                'notify'        => $shipment->dmNotify?->name ?? '',
                'f_destination' => $defaultFdest,
                'f_eta'         => $defaultFeta,
                'commodity_pkg' => $qty > 0 ? trim(self::formatQty($qty) . ' ' . strtoupper($unit)) : '',
                'has_metrics'   => ($qty > 0 || $kgs > 0 || $cbm > 0),
                'pcs'           => $qty,
                'kgs'           => $kgs,
                'lbs'           => $lbs,
                'cbm'           => $cbm,
                'cft'           => $cft,
                'term'          => strtoupper((string) ($shipment->freight_term ?: 'PREPAID')),
                'amount'        => $amount,
            ];
        }

        return self::assemble($company, [
            'title'          => 'CARGO MANIFEST',
            'master_label'   => 'MAWB NO.',
            'master_no'      => $shipment->mawb_no ?? '',
            'file_no'        => $shipment->file_no ?? '',
            'hbl_col_label'  => 'HAWB NO.',
            'hbl_unit_label' => 'HAWB(s)',
            'meta_row_1'     => [
                ['label' => 'FLIGHT NO.', 'value' => $shipment->flight_no ?? ''],
                ['label' => 'CARRIER',    'value' => $shipment->carrier?->name ?? ''],
                ['label' => 'DEPARTURE',  'value' => self::formatPort($shipment->depPort)],
                ['label' => 'ETD',        'value' => self::formatDate($shipment->etd)],
            ],
            'meta_row_2'     => [
                ['label' => 'DESTINATION',     'value' => self::formatPort($shipment->dstPort)],
                ['label' => 'ETA',             'value' => self::formatDate($shipment->eta)],
                ['label' => 'PICKUP LOCATION', 'value' => $pickupLoc],
                ['label' => 'PICKUP ETA',      'value' => $pickupEta],
            ],
            'rows'           => $rows,
        ]);
    }

    protected static function assemble(?Company $company, array $data): array
    {
        $rows = $data['rows'] ?? [];
        $hblCount = 0;
        $totalPcs = 0.0;
        $totalKgs = 0.0;
        $totalLbs = 0.0;
        $totalCbm = 0.0;
        $totalCft = 0.0;
        $totalAmount = 0.0;

        foreach ($rows as $row) {
            if (!empty($row['hbl_no'])) {
                $hblCount++;
            }
            $totalPcs += (float) ($row['pcs'] ?? 0);
            $totalKgs += (float) ($row['kgs'] ?? 0);
            $totalLbs += (float) ($row['lbs'] ?? 0);
            $totalCbm += (float) ($row['cbm'] ?? 0);
            $totalCft += (float) ($row['cft'] ?? 0);
            $totalAmount += (float) ($row['amount'] ?? 0);
        }

        $user = Auth::user();
        $tz = $company?->timezone ?: config('app.timezone', 'UTC');
        $preparedAt = Carbon::now($tz);

        $addressLines = [];
        if (!empty($company?->address)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $company->address) as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $addressLines[] = $trimmed;
                }
            }
        }

        return array_merge($data, [
            'company_name'    => $company?->name ?: 'FreitX',
            'company_address' => $addressLines,
            'company_phone'   => $company?->phone ?? '',
            'company_email'   => $company?->email ?? '',
            'prepared_by'     => $user?->name ?: 'SYSTEM',
            'prepared_at'     => $preparedAt->format('m-d-Y H:i') . ' (' . $preparedAt->format('T') . ')',
            'totals'          => [
                'hbl_count' => $hblCount,
                'pcs'       => $totalPcs,
                'kgs'       => $totalKgs,
                'lbs'       => $totalLbs,
                'cbm'       => $totalCbm,
                'cft'       => $totalCft,
                'amount'    => $totalAmount,
            ],
        ]);
    }

    protected static function resolveCompany(?int $companyId): ?Company
    {
        if (!$companyId) {
            return null;
        }
        return Company::find($companyId);
    }

    protected static function formatPort($port): string
    {
        if (!$port) {
            return '';
        }

        $parts = [];
        $name = trim((string) ($port->name ?? ''));
        $state = trim((string) ($port->state ?? ''));
        $country = trim((string) ($port->country?->name ?? ''));

        if ($name !== '') {
            $parts[] = strtoupper($name);
        }
        if ($state !== '' && !str_contains(strtoupper($name), strtoupper($state))) {
            $parts[] = strtoupper($state);
        }

        $label = implode(', ', $parts);
        if ($country !== '') {
            $label .= ($label !== '' ? ' ' : '') . '(' . strtoupper($country) . ')';
        }

        return $label;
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
