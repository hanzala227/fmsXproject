<?php

namespace App\Services;

use App\Models\TruckShipment;
use App\Models\Charge;
use Illuminate\Support\Carbon;

class TruckingDetentionService
{
    public const DEFAULT_FREE_HOURS = 2.0;
    public const DEFAULT_DRIVER_AP_RATE = 65.00;
    public const DEFAULT_CUSTOMER_AR_RATE = 85.00;

    /**
     * Auto-calculate wait time detention and generate driver AP and customer AR charges.
     *
     * @param TruckShipment $shipment
     * @param Carbon|string $arrivalTime
     * @param Carbon|string $departureTime
     * @param float $freeHours
     * @param float $driverApRate
     * @param float $customerArRate
     * @return array
     */
    public function calculateAndAccrueDetention(
        TruckShipment $shipment,
        Carbon|string $arrivalTime,
        Carbon|string $departureTime,
        float $freeHours = self::DEFAULT_FREE_HOURS,
        float $driverApRate = self::DEFAULT_DRIVER_AP_RATE,
        float $customerArRate = self::DEFAULT_CUSTOMER_AR_RATE
    ): array {
        $arrival = Carbon::parse($arrivalTime);
        $departure = Carbon::parse($departureTime);

        $totalMinutes = max(0, $arrival->diffInMinutes($departure));
        $totalHours = round($totalMinutes / 60.0, 2);
        $billableHours = max(0.0, round($totalHours - $freeHours, 2));

        $driverApAmount = round($billableHours * $driverApRate, 2);
        $customerArAmount = round($billableHours * $customerArRate, 2);

        $apCharge = null;
        $arCharge = null;

        if ($billableHours > 0) {
            $companyId = (int) ($shipment->company_id ?: 1);

            // 1. Driver AP Detention Accrual
            $apCharge = Charge::updateOrCreate(
                [
                    'company_id' => $companyId,
                    'chargeable_type' => TruckShipment::class,
                    'chargeable_id' => $shipment->id,
                    'type' => 'AP',
                    'charge_code' => 'DET_TRUCK',
                ],
                [
                    'charge_name' => "Driver Detention ({$billableHours} hrs @ \${$driverApRate}/hr, {$freeHours}h free time excluded)",
                    'mbl_no' => $shipment->file_no,
                    'vendor_id' => $shipment->trucker_id,
                    'qty' => $billableHours,
                    'rate' => $driverApRate,
                    'amount' => $driverApAmount,
                    'total_amount' => $driverApAmount,
                    'currency_id' => 1,
                    'is_invoiced' => false,
                ]
            );

            // 2. Customer AR Detention Billable
            $arCharge = Charge::updateOrCreate(
                [
                    'company_id' => $companyId,
                    'chargeable_type' => TruckShipment::class,
                    'chargeable_id' => $shipment->id,
                    'type' => 'AR',
                    'charge_code' => 'DET_TRUCK',
                ],
                [
                    'charge_name' => "Customer Wait-Time Detention ({$billableHours} hrs @ \${$customerArRate}/hr, {$freeHours}h free time excluded)",
                    'mbl_no' => $shipment->file_no,
                    'bill_to_id' => $shipment->bill_to_id ?? $shipment->customer_id,
                    'qty' => $billableHours,
                    'rate' => $customerArRate,
                    'amount' => $customerArAmount,
                    'total_amount' => $customerArAmount,
                    'currency_id' => 1,
                    'is_invoiced' => false,
                ]
            );

            $shipment->update([
                'driver_arrival_time' => $arrival->toDateTimeString(),
                'driver_departure_time' => $departure->toDateTimeString(),
                'detention_hours' => $billableHours,
                'detention_ap_amount' => $driverApAmount,
                'detention_ar_amount' => $customerArAmount,
            ]);
        }

        return [
            'total_wait_hours' => $totalHours,
            'free_hours' => $freeHours,
            'billable_hours' => $billableHours,
            'driver_ap_amount' => $driverApAmount,
            'customer_ar_amount' => $customerArAmount,
            'ap_charge' => $apCharge,
            'ar_charge' => $arCharge,
        ];
    }
}
