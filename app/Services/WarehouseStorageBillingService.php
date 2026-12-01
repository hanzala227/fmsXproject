<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\WarehouseReceiving;
use App\Models\WarehouseShipping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WarehouseStorageBillingService
{
    public const DEFAULT_FREE_DAYS = 5;
    public const DEFAULT_DAILY_PALLET_RATE = 15.00;
    public const DEFAULT_DAILY_CBM_RATE = 10.00;

    /**
     * Compute elapsed billable days: (Ship Date - Receive Date) - Free Days.
     */
    public function calculateStorageCharges(
        Carbon|string $receiveDate,
        Carbon|string $shipDate,
        int|float $palletCount = 0,
        int $freeDays = self::DEFAULT_FREE_DAYS,
        float $dailyPalletRate = self::DEFAULT_DAILY_PALLET_RATE,
        bool $inclusive = false,
        ?int $explicitDays = null
    ): array {
        $recv = Carbon::parse($receiveDate)->startOfDay();
        $ship = Carbon::parse($shipDate)->startOfDay();

        if ($explicitDays !== null) {
            $totalElapsedDays = max(1, (int) $explicitDays);
        } else {
            $diffDays = (int) $recv->diffInDays($ship);
            $totalElapsedDays = $inclusive ? ($diffDays + 1) : max(1, $diffDays);
        }

        $billableDays = max(0, $totalElapsedDays - $freeDays);
        $palletCount = max(0, (float) $palletCount);
        $totalAmount = round($palletCount * $billableDays * $dailyPalletRate, 2);

        return [
            'receive_date' => $recv->toDateString(),
            'ship_date' => $ship->toDateString(),
            'total_elapsed_days' => $totalElapsedDays,
            'free_days' => $freeDays,
            'billable_days' => $billableDays,
            'pallet_count' => $palletCount,
            'daily_pallet_rate' => $dailyPalletRate,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * Auto-generate draft AR storage invoice upon goods release.
     */
    public function generateStorageInvoice(
        WarehouseShipping $shipping,
        ?WarehouseReceiving $receiving = null,
        int $freeDays = self::DEFAULT_FREE_DAYS,
        float $dailyPalletRate = self::DEFAULT_DAILY_PALLET_RATE,
        ?float $explicitPalletCount = null,
        Carbon|string|null $explicitReceiveDate = null,
        bool $inclusive = false,
        ?int $explicitDays = null
    ): ?Invoice {
        $shipDate = $shipping->shipping_date ? Carbon::parse($shipping->shipping_date) : Carbon::today();
        
        $recvDate = $explicitReceiveDate ? Carbon::parse($explicitReceiveDate) : null;
        $palletCount = $explicitPalletCount !== null ? (float) $explicitPalletCount : 0;

        if ($receiving) {
            if (!$recvDate && $receiving->receiving_date) {
                $recvDate = Carbon::parse($receiving->receiving_date);
            }
            if ($palletCount <= 0 && $receiving->pallet) {
                $palletCount = (float) $receiving->pallet;
            }
        }

        if (!$recvDate) {
            $items = is_array($shipping->items_data) ? $shipping->items_data : [];
            $firstItem = reset($items);
            if (!empty($firstItem['receiving_date'])) {
                $recvDate = Carbon::parse($firstItem['receiving_date']);
            }
            if ($palletCount <= 0 && !empty($firstItem['pallet'])) {
                $palletCount = (float) $firstItem['pallet'];
            }
        }

        if (!$recvDate) {
            $recvDate = $shipDate->copy()->subDays(15);
        }

        if ($palletCount <= 0) {
            $palletCount = 1;
        }

        $calc = $this->calculateStorageCharges(
            $recvDate,
            $shipDate,
            $palletCount,
            $freeDays,
            $dailyPalletRate,
            $inclusive,
            $explicitDays
        );

        if ($calc['total_amount'] <= 0) {
            return null;
        }

        $companyId = (int) ($shipping->company_id ?: 1);
        $customerId = $shipping->customer_id ?: ($receiving?->customer_id ?? $receiving?->bill_to_id ?? 1);

        return DB::transaction(function () use ($shipping, $calc, $companyId, $customerId) {
            $desc = "Warehouse Storage Billing ({$calc['pallet_count']} pallets × {$calc['billable_days']} billable days @ \${$calc['daily_pallet_rate']}/day) - Free Days: {$calc['free_days']}";

            $invoice = Invoice::create([
                'company_id' => $companyId,
                'type' => 'AR',
                'document_type' => 'INV',
                'status' => 'DRAFT',
                'verification_status' => 'Pending Verification',
                'bill_to_id' => $customerId,
                'currency_id' => 1, // USD
                'exchange_rate' => 1.0,
                'total_amount' => $calc['total_amount'],
                'total_amount_usd' => $calc['total_amount'],
                'balance_amount' => $calc['total_amount'],
                'paid_amount' => 0.00,
                'invoice_date' => $calc['ship_date'],
                'due_date' => Carbon::parse($calc['ship_date'])->addDays(30)->toDateString(),
                'invoiceable_type' => WarehouseShipping::class,
                'invoiceable_id' => $shipping->id,
                'remark' => $desc,
            ]);

            $invoice->lines()->create([
                'description' => $desc,
                'qty' => $calc['pallet_count'],
                'rate' => round($calc['billable_days'] * $calc['daily_pallet_rate'], 2),
                'amount' => $calc['total_amount'],
                'charge_code' => 'STORAGE',
                'type' => 'AR',
            ]);

            $shipping->update(['storage_invoice_id' => $invoice->id]);

            return $invoice;
        });
    }
}
