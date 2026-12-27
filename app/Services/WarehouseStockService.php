<?php

namespace App\Services;

use App\Models\WarehouseInventoryItem;
use App\Models\WarehouseReceiving;
use App\Models\WarehouseShipping;
use App\Models\WarehouseStockMovement;
use App\Models\PackageUnit;

class WarehouseStockService
{
    protected function unitId(?string $unitCode): ?int
    {
        if (!$unitCode) {
            return null;
        }
        $u = PackageUnit::where('code', $unitCode)->orWhere('name', $unitCode)->first();
        return $u?->id;
    }

    protected function recordMovement(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        string $sku,
        string $movementType,
        float $qtyIn,
        float $qtyOut,
        float $balanceAfter,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remark = null
    ): void {
        try {
            WarehouseStockMovement::create([
                'company_id' => $companyId,
                'warehouse_id' => $warehouseId,
                'customer_id' => $customerId,
                'sku' => $sku,
                'movement_type' => $movementType,
                'qty_in' => $qtyIn,
                'qty_out' => $qtyOut,
                'balance_after' => $balanceAfter,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reference_no' => $referenceNo,
                'remark' => $remark,
                'created_by' => auth()->id(),
            ]);
        } catch (\Throwable $e) {
            // Ledger write must never break stock movement; log and continue
            \Illuminate\Support\Facades\Log::warning('Stock movement ledger write failed: ' . $e->getMessage());
        }
    }

    public function applyReceivingItems(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        iterable $items,
        string $movementType = 'receiving',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null
    ): void {
        foreach ($items as $item) {
            $sku = trim((string) ($item->sku_no ?? ''));
            if ($sku === '') {
                continue;
            }
            $qty = (float) ($item->qty ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $inv = WarehouseInventoryItem::where('company_id', $companyId)
                ->where('warehouse_id', $warehouseId)
                ->where('customer_id', $customerId)
                ->where('sku', $sku)
                ->lockForUpdate()
                ->first();
            if (!$inv) {
                $inv = WarehouseInventoryItem::create([
                    'company_id' => $companyId,
                    'warehouse_id' => $warehouseId,
                    'customer_id' => $customerId,
                    'sku' => $sku,
                    'item_name' => $item->description ?: $sku,
                    'description' => $item->description,
                    'unit_id' => $this->unitId($item->qty_unit ?? null),
                    'on_hand_qty' => 0,
                    'available_qty' => 0,
                    'allocated_qty' => 0,
                    'weight_kg' => $item->weight_kg ?? 0,
                    'volume_cbm' => $item->measure_cbm ?? 0,
                    'status' => 'enable',
                ]);
            }
            $inv->on_hand_qty = (float) $inv->on_hand_qty + $qty;
            $inv->available_qty = (float) $inv->available_qty + $qty;
            $inv->save();

            $this->recordMovement(
                $companyId, $warehouseId, $customerId, $sku, $movementType,
                $qty, 0, (float) $inv->on_hand_qty,
                $referenceType, $referenceId, $referenceNo
            );
        }
    }

    public function reverseReceivingItems(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        iterable $items,
        string $movementType = 'receiving_reversal',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null
    ): void {
        foreach ($items as $item) {
            $sku = trim((string) ($item->sku_no ?? ''));
            if ($sku === '') {
                continue;
            }
            $qty = (float) ($item->qty ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $inv = WarehouseInventoryItem::where('company_id', $companyId)
                ->where('warehouse_id', $warehouseId)
                ->where('customer_id', $customerId)
                ->where('sku', $sku)
                ->lockForUpdate()
                ->first();
            if ($inv) {
                $inv->on_hand_qty = max(0, (float) $inv->on_hand_qty - $qty);
                $inv->available_qty = max(0, (float) $inv->available_qty - $qty);
                $inv->save();

                $this->recordMovement(
                    $companyId, $warehouseId, $customerId, $sku, $movementType,
                    0, $qty, (float) $inv->on_hand_qty,
                    $referenceType, $referenceId, $referenceNo
                );
            }
        }
    }

    public function applyShippingItems(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        array $itemsData,
        string $movementType = 'shipping',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null
    ): void {
        foreach ($itemsData as $itemData) {
            $sku = trim((string) ($itemData['sku_no'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $qty = (float) ($itemData['shipping_qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $inv = WarehouseInventoryItem::where('company_id', $companyId)
                ->where('warehouse_id', $warehouseId)
                ->where('customer_id', $customerId)
                ->where('sku', $sku)
                ->lockForUpdate()
                ->first();
            if (!$inv || (float) $inv->on_hand_qty < $qty) {
                $available = $inv ? (float) $inv->on_hand_qty : 0;
                throw new \RuntimeException("Insufficient stock for SKU {$sku}. Available: {$available}, required: {$qty}.");
            }
            $inv->on_hand_qty = (float) $inv->on_hand_qty - $qty;
            $inv->available_qty = max(0, (float) $inv->available_qty - $qty);
            $inv->save();

            $this->recordMovement(
                $companyId, $warehouseId, $customerId, $sku, $movementType,
                0, $qty, (float) $inv->on_hand_qty,
                $referenceType, $referenceId, $referenceNo
            );
        }
    }

    public function reverseShippingItems(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        array $itemsData,
        string $movementType = 'shipping_reversal',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null
    ): void {
        foreach ($itemsData as $itemData) {
            $sku = trim((string) ($itemData['sku_no'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $qty = (float) ($itemData['shipping_qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $inv = WarehouseInventoryItem::where('company_id', $companyId)
                ->where('warehouse_id', $warehouseId)
                ->where('customer_id', $customerId)
                ->where('sku', $sku)
                ->lockForUpdate()
                ->first();
            if ($inv) {
                $inv->on_hand_qty = (float) $inv->on_hand_qty + $qty;
                $inv->available_qty = (float) $inv->available_qty + $qty;
                $inv->save();

                $this->recordMovement(
                    $companyId, $warehouseId, $customerId, $sku, $movementType,
                    $qty, 0, (float) $inv->on_hand_qty,
                    $referenceType, $referenceId, $referenceNo
                );
            }
        }
    }

    public function applyReceiving(WarehouseReceiving $receiving): void
    {
        $receiving->loadMissing('receipt');
        $this->applyReceivingItems(
            (int) $receiving->company_id,
            $receiving->receipt?->warehouse_id,
            $receiving->customer_id ?? $receiving->receipt?->customer_id,
            $receiving->items()->get(),
            'receiving',
            WarehouseReceiving::class,
            $receiving->id,
            $receiving->receipt?->receipt_no
        );
    }

    public function reverseReceiving(WarehouseReceiving $receiving): void
    {
        $receiving->loadMissing('receipt');
        $this->reverseReceivingItems(
            (int) $receiving->company_id,
            $receiving->receipt?->warehouse_id,
            $receiving->customer_id ?? $receiving->receipt?->customer_id,
            $receiving->items()->get(),
            'receiving_reversal',
            WarehouseReceiving::class,
            $receiving->id,
            $receiving->receipt?->receipt_no
        );
    }

    public function applyShipping(WarehouseShipping $shipping): void
    {
        $items = is_array($shipping->items_data) ? $shipping->items_data : [];
        $this->applyShippingItems(
            (int) $shipping->company_id,
            $shipping->warehouse_id,
            $shipping->customer_id,
            $items,
            'shipping',
            WarehouseShipping::class,
            $shipping->id,
            $shipping->shipping_no
        );
    }

    public function reverseShipping(WarehouseShipping $shipping): void
    {
        $items = is_array($shipping->items_data) ? $shipping->items_data : [];
        $this->reverseShippingItems(
            (int) $shipping->company_id,
            $shipping->warehouse_id,
            $shipping->customer_id,
            $items,
            'shipping_reversal',
            WarehouseShipping::class,
            $shipping->id,
            $shipping->shipping_no
        );
    }

    /**
     * Generic stock adjustment (damage, shortage, return, cycle count, manual).
     * $direction: 'in' increases on_hand, 'out' decreases.
     */
    public function adjustStock(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        string $sku,
        float $qty,
        string $movementType,
        string $direction = 'out',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remark = null
    ): void {
        if ($sku === '' || $qty <= 0) {
            return;
        }
        $inv = WarehouseInventoryItem::where('company_id', $companyId)
            ->where('warehouse_id', $warehouseId)
            ->where('customer_id', $customerId)
            ->where('sku', $sku)
            ->lockForUpdate()
            ->first();
        if (!$inv) {
            if ($direction !== 'in') {
                throw new \RuntimeException("SKU {$sku} not found in inventory.");
            }
            $inv = WarehouseInventoryItem::create([
                'company_id' => $companyId,
                'warehouse_id' => $warehouseId,
                'customer_id' => $customerId,
                'sku' => $sku,
                'item_name' => $sku,
                'on_hand_qty' => 0,
                'available_qty' => 0,
                'allocated_qty' => 0,
                'held_qty' => 0,
                'status' => 'enable',
            ]);
        }
        if ($direction === 'in') {
            $inv->on_hand_qty = (float) $inv->on_hand_qty + $qty;
            $inv->available_qty = (float) $inv->available_qty + $qty;
            $qtyIn = $qty; $qtyOut = 0;
        } else {
            if ((float) $inv->on_hand_qty < $qty) {
                throw new \RuntimeException("Insufficient stock for SKU {$sku}. Available: {$inv->on_hand_qty}, required: {$qty}.");
            }
            $inv->on_hand_qty = (float) $inv->on_hand_qty - $qty;
            $inv->available_qty = max(0, (float) $inv->available_qty - $qty);
            $qtyIn = 0; $qtyOut = $qty;
        }
        $inv->save();

        $this->recordMovement(
            $companyId, $warehouseId, $customerId, $sku, $movementType,
            $qtyIn, $qtyOut, (float) $inv->on_hand_qty,
            $referenceType, $referenceId, $referenceNo, $remark
        );
    }

    public function holdStock(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        string $sku,
        float $qty,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remark = null
    ): void {
        if ($sku === '' || $qty <= 0) {
            return;
        }
        $inv = WarehouseInventoryItem::where('company_id', $companyId)
            ->where('warehouse_id', $warehouseId)
            ->where('customer_id', $customerId)
            ->where('sku', $sku)
            ->lockForUpdate()
            ->first();
        if (!$inv || (float) $inv->available_qty < $qty) {
            $avail = $inv ? (float) $inv->available_qty : 0;
            throw new \RuntimeException("Insufficient available stock to hold for SKU {$sku}. Available: {$avail}, required: {$qty}.");
        }
        $inv->held_qty = (float) $inv->held_qty + $qty;
        $inv->available_qty = max(0, (float) $inv->available_qty - $qty);
        $inv->save();

        $this->recordMovement(
            $companyId, $warehouseId, $customerId, $sku, 'hold',
            0, $qty, (float) $inv->on_hand_qty,
            $referenceType, $referenceId, $referenceNo, $remark
        );
    }

    public function releaseHold(
        int $companyId,
        ?int $warehouseId,
        ?int $customerId,
        string $sku,
        float $qty,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remark = null
    ): void {
        if ($sku === '' || $qty <= 0) {
            return;
        }
        $inv = WarehouseInventoryItem::where('company_id', $companyId)
            ->where('warehouse_id', $warehouseId)
            ->where('customer_id', $customerId)
            ->where('sku', $sku)
            ->lockForUpdate()
            ->first();
        if ($inv) {
            $inv->held_qty = max(0, (float) $inv->held_qty - $qty);
            $inv->available_qty = (float) $inv->available_qty + $qty;
            $inv->save();

            $this->recordMovement(
                $companyId, $warehouseId, $customerId, $sku, 'release',
                $qty, 0, (float) $inv->on_hand_qty,
                $referenceType, $referenceId, $referenceNo, $remark
            );
        }
    }

    public function transferStock(
        int $companyId,
        ?int $fromWarehouseId,
        ?int $toWarehouseId,
        ?int $customerId,
        string $sku,
        float $qty,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remark = null
    ): void {
        if ($sku === '' || $qty <= 0) {
            return;
        }
        $this->adjustStock($companyId, $fromWarehouseId, $customerId, $sku, $qty, 'transfer_out', 'out', $referenceType, $referenceId, $referenceNo, $remark);
        $this->adjustStock($companyId, $toWarehouseId, $customerId, $sku, $qty, 'transfer_in', 'in', $referenceType, $referenceId, $referenceNo, $remark);
    }
}

