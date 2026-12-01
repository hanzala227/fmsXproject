<?php

namespace App\Services;

use App\Models\OceanImportContainer;
use App\Models\OceanExportContainer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DemurrageCalculationService
{
    /**
     * Standard default terminal demurrage daily rate (USD).
     */
    public const DEFAULT_DEMURRAGE_RATE = 175.00;

    /**
     * Standard default carrier per diem / detention daily rate (USD).
     */
    public const DEFAULT_DETENTION_RATE = 150.00;

    /**
     * Calculate comprehensive Demurrage and Detention (D&D) status for a container.
     *
     * @param Model|OceanImportContainer|OceanExportContainer $container
     * @param Carbon|null $asOfDate
     * @return array
     */
    public function calculateContainerStatus(Model $container, ?Carbon $asOfDate = null): array
    {
        $today = $asOfDate ? $asOfDate->copy()->startOfDay() : Carbon::today();

        $lfd = $container->lfd ? Carbon::parse($container->lfd)->startOfDay() : null;
        $fdd = $container->fdd ? Carbon::parse($container->fdd)->startOfDay() : null;
        $pickupDate = $container->pickup_date ? Carbon::parse($container->pickup_date)->startOfDay() :
            ($container->gate_out_date ? Carbon::parse($container->gate_out_date)->startOfDay() : null);
        $emptyRetDate = $container->empty_ret_date ? Carbon::parse($container->empty_ret_date)->startOfDay() : null;
        $isComplete = (bool) ($container->is_complete || ($pickupDate && $emptyRetDate));

        // 1. Demurrage Calculation (Port / Ramp Storage)
        $demurrageDays = 0;
        $daysToLfd = null;

        if ($lfd) {
            if ($pickupDate) {
                // Container departed terminal
                if ($pickupDate->gt($lfd)) {
                    $demurrageDays = (int) $lfd->diffInDays($pickupDate);
                }
            } else {
                // Container is currently at terminal
                $daysToLfd = (int) $today->diffInDays($lfd, false);
                if ($today->gt($lfd)) {
                    $demurrageDays = (int) $lfd->diffInDays($today);
                }
            }
        }

        $demurrageAmount = $demurrageDays * self::DEFAULT_DEMURRAGE_RATE;

        // 2. Detention Calculation (Carrier Equipment Per Diem)
        $detentionDays = 0;
        $daysToFdd = null;

        if ($fdd) {
            if ($emptyRetDate) {
                // Empty returned to depot
                if ($emptyRetDate->gt($fdd)) {
                    $detentionDays = (int) $fdd->diffInDays($emptyRetDate);
                }
            } elseif ($pickupDate) {
                // Picked up from port, in customer custody, not yet returned
                $daysToFdd = (int) $today->diffInDays($fdd, false);
                if ($today->gt($fdd)) {
                    $detentionDays = (int) $fdd->diffInDays($today);
                }
            }
        }

        $detentionAmount = $detentionDays * self::DEFAULT_DETENTION_RATE;
        $totalLiability = $demurrageAmount + $detentionAmount;

        // 3. Status Determination
        if ($isComplete) {
            $status = 'COMPLETED';
            $badge = [
                'text'  => 'Completed',
                'bg'    => '#f1f5f9',
                'color' => '#64748b',
                'title' => 'Equipment returned and cycle completed',
            ];
        } elseif ($pickupDate && !$fdd) {
            $status = 'PICKED_UP';
            $badge = [
                'text'  => 'Gate-Out Complete',
                'bg'    => '#e0f2fe',
                'color' => '#0369a1',
                'title' => 'Container picked up on ' . $pickupDate->format('m-d-Y'),
            ];
        } elseif (!$lfd) {
            $status = 'NO_LFD';
            $badge = [
                'text'  => 'No LFD',
                'bg'    => '#f3f4f6',
                'color' => '#9ca3af',
                'title' => 'Last Free Day not entered',
            ];
        } elseif ($daysToLfd < 0 || $demurrageDays > 0) {
            $status = 'CRITICAL';
            $overdueCount = $demurrageDays ?: abs($daysToLfd);
            $badge = [
                'text'  => "Demurrage ({$overdueCount}d overdue)",
                'bg'    => '#fee2e2',
                'color' => '#b91c1c',
                'title' => "Demurrage accruing: \${$demurrageAmount} total liability",
            ];
        } elseif ($daysToLfd <= 2) {
            $status = 'WARNING';
            $badge = [
                'text'  => "Expiring ({$daysToLfd}d left)",
                'bg'    => '#fef3c7',
                'color' => '#b45309',
                'title' => "LFD expires in {$daysToLfd} days. Drayage dispatch urgent.",
            ];
        } else {
            $status = 'SAFE';
            $badge = [
                'text'  => "Safe ({$daysToLfd}d left)",
                'bg'    => '#dcfce7',
                'color' => '#15803d',
                'title' => "Within free time until " . $lfd->format('m-d-Y'),
            ];
        }

        $isAlertRequired = (!$pickupDate && $lfd !== null && ($daysToLfd <= 2 || $demurrageDays > 0));

        return [
            'status'            => $status,
            'status_badge'      => $badge,
            'days_to_lfd'       => $daysToLfd,
            'days_to_fdd'       => $daysToFdd,
            'demurrage_days'    => $demurrageDays,
            'demurrage_amount'  => $demurrageAmount,
            'detention_days'    => $detentionDays,
            'detention_amount'  => $detentionAmount,
            'total_dd_amount'   => $totalLiability,
            'is_alert_required' => $isAlertRequired,
            'lfd_formatted'     => $lfd ? $lfd->format('m-d-Y') : null,
            'fdd_formatted'     => $fdd ? $fdd->format('m-d-Y') : null,
        ];
    }

    /**
     * Retrieve all containers at risk of or incurring Demurrage & Detention for a company.
     *
     * @param int|null $companyId
     * @param int $withinDays
     * @return Collection
     */
    public function getContainersAtRisk(?int $companyId = null, int $withinDays = 2): Collection
    {
        $today = Carbon::today();
        $cutoffDate = $today->copy()->addDays($withinDays);

        // Scan Ocean Import Containers
        $importContainers = OceanImportContainer::with(['oceanImport'])
            ->whereNotNull('lfd')
            ->whereNull('pickup_date')
            ->whereNull('gate_out_date')
            ->where('is_complete', false)
            ->where('lfd', '<=', $cutoffDate)
            ->when($companyId, fn($q) => $q->where('company_id', $companyId))
            ->get();

        // Scan Ocean Export Containers
        $exportContainers = OceanExportContainer::with(['oceanExport'])
            ->whereNotNull('lfd')
            ->whereNull('pickup_date')
            ->whereNull('gate_out_date')
            ->where('is_complete', false)
            ->where('lfd', '<=', $cutoffDate)
            ->when($companyId, fn($q) => $q->where('company_id', $companyId))
            ->get();

        $allAtRisk = collect();

        foreach ($importContainers as $c) {
            $analysis = $this->calculateContainerStatus($c, $today);
            if ($analysis['is_alert_required']) {
                $allAtRisk->push([
                    'type'             => 'Ocean Import',
                    'shipment_id'      => $c->ocean_import_id,
                    'file_no'          => $c->oceanImport?->file_no ?? ('OIM-' . $c->ocean_import_id),
                    'container_id'     => $c->id,
                    'container_no'     => $c->container_no ?? 'UNKNOWN',
                    'lfd'              => $analysis['lfd_formatted'],
                    'days_to_lfd'      => $analysis['days_to_lfd'],
                    'demurrage_amount' => $analysis['demurrage_amount'],
                    'status'           => $analysis['status'],
                    'badge'            => $analysis['status_badge'],
                    'created_at'       => $c->created_at ?? now(),
                ]);
            }
        }

        foreach ($exportContainers as $c) {
            $analysis = $this->calculateContainerStatus($c, $today);
            if ($analysis['is_alert_required']) {
                $allAtRisk->push([
                    'type'             => 'Ocean Export',
                    'shipment_id'      => $c->ocean_export_id,
                    'file_no'          => $c->oceanExport?->file_no ?? ('OEX-' . $c->ocean_export_id),
                    'container_id'     => $c->id,
                    'container_no'     => $c->container_no ?? 'UNKNOWN',
                    'lfd'              => $analysis['lfd_formatted'],
                    'days_to_lfd'      => $analysis['days_to_lfd'],
                    'demurrage_amount' => $analysis['demurrage_amount'],
                    'status'           => $analysis['status'],
                    'badge'            => $analysis['status_badge'],
                    'created_at'       => $c->created_at ?? now(),
                ]);
            }
        }

        return $allAtRisk->sortBy('days_to_lfd')->values();
    }

    /**
     * Auto-generate draft AP charges (payable to ocean line) and draft AR charges (billable to customer with configurable markup)
     * attached to the shipment charges.
     *
     * @param Model $container
     * @param float $markupPercent Default 15% markup
     * @param Carbon|null $asOfDate
     * @return array ['status' => array, 'ap_charge' => \App\Models\Charge|null, 'ar_charge' => \App\Models\Charge|null]
     */
    public function autoAccrueCharges(Model $container, float $markupPercent = 15.0, ?Carbon $asOfDate = null): array
    {
        $status = $this->calculateContainerStatus($container, $asOfDate);
        $demurrageDays = (int) ($status['demurrage_days'] ?? 0);
        $detentionDays = (int) ($status['detention_days'] ?? 0);
        $costAmount = (float) ($status['demurrage_amount'] > 0 ? $status['demurrage_amount'] : $status['detention_amount']);

        if ($costAmount <= 0) {
            return [
                'status' => $status,
                'ap_charge' => null,
                'ar_charge' => null,
            ];
        }

        // Determine parent shipment
        $shipment = null;
        if (method_exists($container, 'oceanImport') && $container->oceanImport) {
            $shipment = $container->oceanImport;
        } elseif (method_exists($container, 'oceanExport') && $container->oceanExport) {
            $shipment = $container->oceanExport;
        }

        if (!$shipment) {
            return [
                'status' => $status,
                'ap_charge' => null,
                'ar_charge' => null,
            ];
        }

        $companyId = (int) ($shipment->company_id ?? $container->company_id);
        $billableAmount = round($costAmount * (1.0 + ($markupPercent / 100.0)), 2);
        $isDetention = ($status['demurrage_amount'] <= 0 && $status['detention_amount'] > 0);
        $chargeCode = $isDetention ? 'DET' : 'DEM';
        $overdueDays = $isDetention ? $detentionDays : $demurrageDays;
        $containerNo = $container->container_no ?: 'Equipment';

        // 1. AP Accrual (Payable to Ocean Line / Carrier)
        $apCharge = \App\Models\Charge::updateOrCreate(
            [
                'company_id' => $companyId,
                'chargeable_type' => get_class($shipment),
                'chargeable_id' => $shipment->id,
                'type' => 'AP',
                'charge_code' => $chargeCode,
            ],
            [
                'charge_name' => ($isDetention ? 'Equipment Detention Per Diem' : 'Terminal Demurrage Storage') . " ({$overdueDays}d overdue: {$containerNo})",
                'mbl_no' => $shipment->mbl_no,
                'vendor_id' => $shipment->carrier_id ?? null,
                'qty' => $overdueDays,
                'rate' => $isDetention ? self::DEFAULT_DETENTION_RATE : self::DEFAULT_DEMURRAGE_RATE,
                'amount' => $costAmount,
                'total_amount' => $costAmount,
                'currency_id' => 1,
                'is_invoiced' => false,
            ]
        );

        // 2. AR Billable (Receivable from Customer with Markup)
        $customerId = $shipment->dm_customer_id ?? $shipment->customer_id ?? $shipment->dm_bill_to_id ?? null;
        $arCharge = \App\Models\Charge::updateOrCreate(
            [
                'company_id' => $companyId,
                'chargeable_type' => get_class($shipment),
                'chargeable_id' => $shipment->id,
                'type' => 'AR',
                'charge_code' => $chargeCode,
            ],
            [
                'charge_name' => ($isDetention ? 'Equipment Detention Billable' : 'Terminal Demurrage Billable') . " ({$overdueDays}d overdue: {$containerNo} +{$markupPercent}% markup)",
                'mbl_no' => $shipment->mbl_no,
                'bill_to_id' => $customerId,
                'qty' => $overdueDays,
                'rate' => round($billableAmount / max(1, $overdueDays), 2),
                'amount' => $billableAmount,
                'total_amount' => $billableAmount,
                'currency_id' => 1,
                'is_invoiced' => false,
            ]
        );

        return [
            'status' => $status,
            'ap_charge' => $apCharge,
            'ar_charge' => $arCharge,
        ];
    }
}
