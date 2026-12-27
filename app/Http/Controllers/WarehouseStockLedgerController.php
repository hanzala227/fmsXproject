<?php

namespace App\Http\Controllers;

use App\Models\WarehouseStockMovement;
use App\Models\TradePartner;
use Illuminate\Http\Request;

class WarehouseStockLedgerController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(WarehouseStockMovement::query(), $companyId)
            ->with(['warehouse', 'customer']);

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }
        if ($request->filled('sku')) {
            $query->where('sku', 'like', '%' . $request->sku . '%');
        }
        if ($request->filled('movement_type')) {
            $query->where('movement_type', $request->movement_type);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        $movements = $query->orderBy('id', 'desc')->paginate(50)->withQueryString();

        $warehouses = $this->scopeTenant(TradePartner::query(), $companyId)
            ->whereIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])->get();
        $customers = $this->scopeTenant(TradePartner::query(), $companyId)
            ->whereIn('type', ['CS', 'CLIENT'])->get();

        return view('warehouse.ledger.index', compact('movements', 'warehouses', 'customers'));
    }
}