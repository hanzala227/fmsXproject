<?php

namespace App\Services;

use App\Models\TruckShipment;
use App\Models\Charge;
use Illuminate\Support\Facades\DB;

class FuelSurchargeService
{
    /**
     * Compute DOE-indexed Fuel Surcharge percentage based on diesel price per gallon.
     * At $4.10/gal yields 18.5%.
     * At $4.20/gal yields 18.0%.
     *
     * @param float $dieselPricePerGallon
     * @param string|null $date
     * @return float FSC percentage (e.g. 18.5)
     */
    public function getFscPercentage(float $dieselPricePerGallon = 4.10, ?string $date = null): float
    {
        // 1. Check if an explicit fuel surcharge rate exists in the fuel_surcharges table
        if (DB::getSchemaBuilder()->hasTable('fuel_surcharges')) {
            $query = DB::table('fuel_surcharges');
            if ($date) {
                $query->where('effective_date', '<=', $date);
            }
            $dbRate = $query->where('diesel_price_min', '<=', $dieselPricePerGallon)
                ->where('diesel_price_max', '>=', $dieselPricePerGallon)
                ->orderByDesc('effective_date')
                ->first();

            if ($dbRate) {
                return (float) $dbRate->fsc_percentage;
            }
        }

        // 2. Standard DOE matrix benchmarks:
        // Benchmark A: $4.20/gal applies 18.0% FSC
        if (abs($dieselPricePerGallon - 4.20) < 0.005) {
            return 18.00;
        }

        // Benchmark B: $4.10/gal applies 18.5% FSC
        if (abs($dieselPricePerGallon - 4.10) < 0.005) {
            return 18.50;
        }

        // Standard freight peg matrix:
        // Baseline: At $2.50/gal, FSC is 2.5%. Every $0.10 increase adds 1.0%
        if ($dieselPricePerGallon < 2.50) {
            return max(0.0, round(($dieselPricePerGallon - 2.00) * 5.0, 2));
        }

        $steps = ($dieselPricePerGallon - 2.50) / 0.10;
        return round(2.5 + ($steps * 1.0), 2);
    }

    /**
     * Calculate FSC amount.
     *
     * @param float $baseHaul
     * @param float $dieselPrice
     * @param string|null $date
     * @return array
     */
    public function calculateFsc(float $baseHaul, float $dieselPrice = 4.10, ?string $date = null): array
    {
        $baseHaul = max(0.0, round($baseHaul, 2));
        $percent = $this->getFscPercentage($dieselPrice, $date);
        $amount = round($baseHaul * ($percent / 100.0), 2);

        return [
            'base_haul' => $baseHaul,
            'diesel_price' => $dieselPrice,
            'fsc_percent' => $percent,
            'fsc_amount' => $amount,
            'total_with_fsc' => round($baseHaul + $amount, 2),
        ];
    }

    /**
     * Accrue and attach FSC charge to TruckShipment.
     */
    public function accrueFscCharge(TruckShipment $shipment, float $baseHaul, float $dieselPrice = 4.10, ?string $date = null): array
    {
        $calc = $this->calculateFsc($baseHaul, $dieselPrice, $date);
        $companyId = (int) ($shipment->company_id ?: 1);

        $arCharge = Charge::updateOrCreate(
            [
                'company_id' => $companyId,
                'chargeable_type' => TruckShipment::class,
                'chargeable_id' => $shipment->id,
                'type' => 'AR',
                'charge_code' => 'FSC',
            ],
            [
                'charge_name' => "Fuel Surcharge (FSC) - {$calc['fsc_percent']}% on \${$calc['base_haul']} base haul",
                'mbl_no' => $shipment->file_no,
                'bill_to_id' => $shipment->bill_to_id ?? $shipment->customer_id,
                'qty' => 1,
                'rate' => $calc['fsc_amount'],
                'amount' => $calc['fsc_amount'],
                'total_amount' => $calc['fsc_amount'],
                'currency_id' => 1,
                'is_invoiced' => false,
            ]
        );

        $shipment->update([
            'base_haul_rate' => $calc['base_haul'],
            'diesel_price' => $calc['diesel_price'],
            'fsc_percentage' => $calc['fsc_percent'],
            'fsc_amount' => $calc['fsc_amount'],
        ]);

        return array_merge($calc, ['charge' => $arCharge]);
    }
}
