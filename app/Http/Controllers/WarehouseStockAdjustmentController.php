<?php

namespace App\Http\Controllers;

use App\Models\TradePartner;
use App\Models\Office;
use App\Models\User;
use App\Models\WarehouseStockMovement;
use App\Services\WarehouseStockService;
use Illuminate\Http\Request;

class WarehouseStockAdjustmentController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $warehouses = $this->scopeTenant(TradePartner::query(), $companyId)->whereIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])->orderBy('name')->get();
        $customers = $this->scopeTenant(TradePartner::query(), $companyId)->whereNotIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])->whereNotNull('name')->orderBy('name')->get();

        $movements = WarehouseStockMovement::where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->paginate(30)->withQueryString();

        return view('warehouse.adjustments.index', compact('warehouses', 'customers', 'movements'));
    }

    public function store(Request $request)
    {
        $companyId = $this->getCompanyId(true);
        $validated = $request->validate([
            'warehouse_id' => 'required|integer|exists:trade_partners,id',
            'customer_id' => 'nullable|integer|exists:trade_partners,id',
            'sku' => 'required|string|max:255',
            'qty' => 'required|numeric|min:0.001',
            'type' => 'required|string|in:adjustment_in,adjustment_out,damage,shortage,return,cycle_count,hold,release,transfer',
            'direction' => 'nullable|string|in:in,out',
            'to_warehouse_id' => 'nullable|integer|exists:trade_partners,id',
            'remark' => 'nullable|string|max:500',
        ]);

        $svc = app(WarehouseStockService::class);
        $sku = trim($validated['sku']);
        $qty = (float) $validated['qty'];
        $wh = (int) $validated['warehouse_id'];
        $cust = $validated['customer_id'] ? (int) $validated['customer_id'] : null;
        $remark = $validated['remark'] ?? null;

        try {
            switch ($validated['type']) {
                case 'adjustment_in':
                case 'return':
                    $svc->adjustStock($companyId, $wh, $cust, $sku, $qty, $validated['type'], 'in', null, null, null, $remark);
                    break;
                case 'adjustment_out':
                case 'damage':
                case 'shortage':
                    $svc->adjustStock($companyId, $wh, $cust, $sku, $qty, $validated['type'], 'out', null, null, null, $remark);
                    break;
                case 'cycle_count':
                    $dir = $validated['direction'] ?? 'out';
                    $svc->adjustStock($companyId, $wh, $cust, $sku, $qty, 'cycle_count', $dir, null, null, null, $remark);
                    break;
                case 'hold':
                    $svc->holdStock($companyId, $wh, $cust, $sku, $qty, null, null, null, $remark);
                    break;
                case 'release':
                    $svc->releaseHold($companyId, $wh, $cust, $sku, $qty, null, null, null, $remark);
                    break;
                case 'transfer':
                    if (empty($validated['to_warehouse_id'])) {
                        return redirect()->back()->withInput()->withErrors(['to_warehouse_id' => 'Destination warehouse is required for transfer.']);
                    }
                    $svc->transferStock($companyId, $wh, (int) $validated['to_warehouse_id'], $cust, $sku, $qty, null, null, null, $remark);
                    break;
            }
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('warehouse.adjustments.index')->with('success', 'Stock adjustment applied successfully.');
    }
}
