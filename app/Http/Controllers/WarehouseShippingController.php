<?php

namespace App\Http\Controllers;

use App\Models\WarehouseShipping;
use App\Models\TradePartner;
use App\Models\Office;
use App\Models\User;
use App\Models\Document;
use App\Http\Requests\StoreWarehouseShippingRequest;
use App\Http\Requests\UpdateWarehouseShippingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WarehouseShippingController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(WarehouseShipping::query(), $companyId)->with(['warehouse', 'customer', 'office', 'operator', 'billTo', 'shipTo', 'trucker']);

        $this->applyFiltersToQuery($query, $request);

        $sortField = $request->get('sort', 'created_at');
        $sortDir = $request->get('dir', 'desc');
        $allowedSorts = ['shipping_no', 'shipping_date', 'order_date', 'out_date', 'status', 'created_at'];
        if (!in_array($sortField, $allowedSorts)) $sortField = 'created_at';
        if (!in_array($sortDir, ['asc', 'desc'])) $sortDir = 'desc';

        $shippings = $query->orderBy($sortField, $sortDir)->paginate(20)->withQueryString();

        if ($request->ajax()) {
            return view('warehouse.shipping.list', compact('shippings'));
        }

        $users = User::when($companyId, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->get();
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->get();

        return view('warehouse.shipping.list', compact('shippings', 'users', 'offices', 'tradePartners'));
    }

    private function applyFiltersToQuery($query, Request $request)
    {
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('shipping_no', 'like', "%{$search}%")
                  ->orWhere('order_no', 'like', "%{$search}%")
                  ->orWhere('truck_bl_no', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($rq) => $rq->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('warehouse', fn($rq) => $rq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('filter_shipping_no')) {
            $query->where('shipping_no', 'like', "%{$request->filter_shipping_no}%");
        }
        if ($request->filled('filter_customer')) {
            $query->whereHas('customer', fn($q) => $q->where('name', 'like', "%{$request->filter_customer}%"));
        }
        if ($request->filled('filter_warehouse')) {
            $query->whereHas('warehouse', fn($q) => $q->where('name', 'like', "%{$request->filter_warehouse}%"));
        }
        if ($request->filled('filter_office')) {
            $query->whereHas('office', fn($q) => $q->where('code', 'like', "%{$request->filter_office}%"));
        }
        if ($request->filled('filter_status')) {
            $query->where('status', 'like', "%{$request->filter_status}%");
        }
        if ($request->filled('filter_shipping_date')) {
            $query->where('shipping_date', 'like', "%{$request->filter_shipping_date}%");
        }
        if ($request->filled('filter_out_date')) {
            $query->where('out_date', 'like', "%{$request->filter_out_date}%");
        }
        if ($request->filled('filter_order_no')) {
            $query->where('order_no', 'like', "%{$request->filter_order_no}%");
        }
        if ($request->filled('filter_order_date')) {
            $query->where('order_date', 'like', "%{$request->filter_order_date}%");
        }
        if ($request->filled('filter_truck_bl_no')) {
            $query->where('truck_bl_no', 'like', "%{$request->filter_truck_bl_no}%");
        }
        if ($request->filled('filter_trucker')) {
            $query->whereHas('trucker', fn($q) => $q->where('name', 'like', "%{$request->filter_trucker}%"));
        }
        if ($request->filled('filter_ship_to')) {
            $query->whereHas('shipTo', fn($q) => $q->where('name', 'like', "%{$request->filter_ship_to}%"));
        }
        if ($request->filled('filter_pallet')) {
            $query->where('pallet', 'like', "%{$request->filter_pallet}%");
        }

        return $query;
    }

    public function create()
    {
        $companyId = $this->getCompanyId(false);
        $warehouses = $this->scopeTenant(TradePartner::query(), $companyId)->whereIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])->orderBy('name')->get();
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->get();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->get();
        $users = User::when($companyId, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        return view('warehouse.shipping.create', compact('warehouses', 'tradePartners', 'offices', 'users'));
    }

    public function store(StoreWarehouseShippingRequest $request)
    {
        DB::beginTransaction();
        try {
            $companyId = $this->getCompanyId(true);
            $data = $request->validated();
            $data['company_id'] = $companyId;

            if (empty($data['shipping_no'])) {
                $data['shipping_no'] = \App\Services\DocumentSequenceService::generateNumber('WS', WarehouseShipping::class, 'shipping_no', $companyId);
            }

            if ($request->filled('memos_json')) {
                $data['memos_data'] = json_decode($request->input('memos_json'), true);
            }
            if ($request->filled('items_json')) {
                $data['items_data'] = json_decode($request->input('items_json'), true);
            }

            $shipping = WarehouseShipping::create($data);

            // Reduce stock from shipped items (throws if insufficient)
            app(\App\Services\WarehouseStockService::class)->applyShipping($shipping);

            DB::commit();

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Shipping record created successfully.',
                    'shipping' => $shipping->fresh()->load(['warehouse', 'customer', 'office']),
                    'redirect' => route('shipping.edit', $shipping->id),
                ]);
            }

            if ($request->input('save_action') === 'save_new') {
                return redirect()->route('shipping.create')
                    ->with('success', 'Shipping record created successfully.');
            }
            return redirect()->route('shipping.edit', $shipping->id)
                ->with('success', 'Shipping record created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            $safeMsg = \App\Services\SafeError::message($e, 'Failed to create shipping record.');
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $safeMsg], 422);
            }
            return redirect()->back()->withInput()
                ->withErrors(['error' => $safeMsg]);
        }
    }

    public function show($id)
    {
        $companyId = $this->getCompanyId(false);
        $shipping = $this->scopeTenant(WarehouseShipping::query(), $companyId)->with(['warehouse', 'customer', 'office', 'operator'])->findOrFail($id);
        return view('warehouse.shipping.show', compact('shipping'));
    }

    public function edit($id)
    {
        $companyId = $this->getCompanyId(false);
        $shipping = $this->scopeTenant(WarehouseShipping::query(), $companyId)->with(['documents.uploader'])->findOrFail($id);
        $docData = $shipping->documents->map(fn($d) => [
            'id' => $d->id,
            'file_name' => $d->file_name,
            'file_extension' => $d->file_extension,
            'file_size' => $d->file_size,
            'uploader_name' => $d->uploader->name ?? 'N/A',
            'created_at' => $d->created_at?->format('Y-m-d') ?? '',
        ])->values()->toArray();
        $memoData = $shipping->memos_data ?? [];
        $warehouses = $this->scopeTenant(TradePartner::query(), $companyId)->whereIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])->orderBy('name')->get();
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->get();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->get();
        $users = User::when($companyId, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        return view('warehouse.shipping.create', compact(
            'shipping', 'warehouses', 'tradePartners', 'offices', 'users', 'docData', 'memoData'
        ));
    }

    public function update(UpdateWarehouseShippingRequest $request, $id)
    {
        DB::beginTransaction();
        try {
            $companyId = $this->getCompanyId(true);
            $shipping = $this->scopeTenant(WarehouseShipping::query(), $companyId)->findOrFail($id);

            // Capture old state for stock reversal
            $oldItemsData = is_array($shipping->items_data) ? $shipping->items_data : [];
            $oldWarehouseId = $shipping->warehouse_id;
            $oldCustomerId = $shipping->customer_id;

            app(\App\Services\WarehouseStockService::class)->reverseShippingItems(
                (int) $shipping->company_id,
                $oldWarehouseId,
                $oldCustomerId,
                $oldItemsData,
                'shipping_reversal',
                \App\Models\WarehouseShipping::class,
                $shipping->id,
                $shipping->shipping_no
            );

            $data = $request->validated();
            unset($data['company_id']);

            if (empty($data['shipping_no'])) {
                $data['shipping_no'] = \App\Services\DocumentSequenceService::generateNumber('WS', WarehouseShipping::class, 'shipping_no', $companyId);
            }

            if ($request->filled('memos_json')) {
                $data['memos_data'] = json_decode($request->input('memos_json'), true);
            }
            if ($request->filled('items_json')) {
                $data['items_data'] = json_decode($request->input('items_json'), true);
            }

            $shipping->update($data);

            // Apply new stock (throws if insufficient)
            $shipping->refresh();
            app(\App\Services\WarehouseStockService::class)->applyShipping($shipping);

            DB::commit();

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Shipping record updated successfully.',
                    'shipping' => $shipping->fresh()->load(['warehouse', 'customer', 'office']),
                ]);
            }

            if ($request->input('save_action') === 'save_new') {
                return redirect()->route('shipping.create')
                    ->with('success', 'Shipping record updated successfully.');
            }
            return redirect()->route('shipping.edit', $shipping->id)
                ->with('success', 'Shipping record updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            $safeMsg = \App\Services\SafeError::message($e, 'Failed to update shipping record.');
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $safeMsg], 422);
            }
            return redirect()->back()->withInput()
                ->withErrors(['error' => $safeMsg]);
        }
    }

    public function destroy(Request $request, $id)
    {
        $companyId = $this->getCompanyId(true);
        $shipping = $this->scopeTenant(WarehouseShipping::query(), $companyId)->findOrFail($id);
        app(\App\Services\WarehouseStockService::class)->reverseShipping($shipping);
        $shipping->delete();
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Shipping record deleted successfully.']);
        }
        return redirect()->route('shipping.index')
            ->with('success', 'Shipping record deleted successfully.');
    }

    public function updateColor(Request $request, WarehouseShipping $shipping)
    {
        $companyId = $this->getCompanyId(true);
        if ($shipping->company_id && $shipping->company_id !== $companyId && !auth()->user()->isSuperAdmin()) {
            abort(403);
        }
        $request->validate(['color' => 'nullable|string|max:20']);
        $shipping->update(['color' => $request->color]);
        return response()->json(['success' => true, 'color' => $shipping->color]);
    }

    public function exportCsv(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(WarehouseShipping::query(), $companyId)->with(['warehouse', 'customer', 'office', 'operator', 'trucker']);
        $this->applyFiltersToQuery($query, $request);

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="warehouse-shipping-' . now()->format('Y-m-d') . '.csv"',
            'Cache-Control'       => 'no-cache, no-store, must-revalidate',
        ];

        $callback = function () use ($query) {
            if (ob_get_level()) { ob_end_flush(); }
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, [
                'ID', 'Shipping No.', 'Customer', 'Warehouse', 'Post Date', 'Out Date',
                'Order Date', 'Order No.', 'Truck B/L', 'Status', 'Pallet', 'Office', 'Trucker', 'Operator', 'Created At',
            ]);

            $query->latest()->chunk(200, function ($chunk) use ($file) {
                foreach ($chunk as $s) {
                    fputcsv($file, [
                        $s->id,
                        $s->shipping_no,
                        $s->customer->name ?? '',
                        $s->warehouse->name ?? '',
                        $s->shipping_date ? $s->shipping_date->format('Y-m-d') : '',
                        $s->out_date ? $s->out_date->format('Y-m-d') : '',
                        $s->order_date ? $s->order_date->format('Y-m-d') : '',
                        $s->order_no,
                        $s->truck_bl_no,
                        $s->status,
                        $s->pallet,
                        $s->office->code ?? '',
                        $s->trucker->name ?? '',
                        $s->operator->name ?? '',
                        $s->created_at->format('Y-m-d H:i'),
                    ]);
                }
                flush();
            });
            fclose($file);
        };

        return response()->streamDownload($callback, 'warehouse-shipping-' . now()->format('Y-m-d') . '.csv', $headers);
    }

    public function bulkDelete(Request $request)
    {
        if ($request->isMethod('GET')) {
            return redirect()->route('shipping.index');
        }
        $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|exists:warehouse_shippings,id']);
        $companyId = $this->getCompanyId(true);
        $records = $this->scopeTenant(WarehouseShipping::query(), $companyId)->whereIn('id', $request->ids)->get();
        $stock = app(\App\Services\WarehouseStockService::class);
        foreach ($records as $s) {
            $stock->reverseShipping($s);
        }
        $count = $this->scopeTenant(WarehouseShipping::query(), $companyId)->whereIn('id', $request->ids)->delete();
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $count . ' shipping record(s) deleted successfully.'
            ]);
        }
        return redirect()->route('shipping.index')->with('success', $count . ' record(s) deleted successfully.');
    }

    public function uploadDocument(Request $request, WarehouseShipping $shipping)
    {
        $request->validate(['file' => 'required|file|max:10240']);

        $file = $request->file('file');
        $path = $file->store('documents/shippings', 'public');

        $document = $shipping->documents()->create([
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_extension' => $file->getClientOriginalExtension(),
            'file_size' => $file->getSize(),
            'uploaded_by' => auth()->id(),
        ]);

        $document->load('uploader');

        return response()->json([
            'success' => true,
            'document' => [
                'id' => $document->id,
                'file_name' => $document->file_name,
                'file_extension' => $document->file_extension,
                'file_size' => $document->file_size,
                'uploader_name' => $document->uploader?->name ?? 'N/A',
                'created_at' => $document->created_at?->format('Y-m-d') ?? '',
            ],
        ]);
    }

    public function deleteDocument(Document $document)
    {
        $parent = $document->documentable;
        $user = auth()->user();
        if ($user && !$user->isSuperAdmin()) {
            if ($document->company_id && $document->company_id !== $user->company_id) {
                abort(403, 'Unauthorized access to document.');
            }
            if ($document->documentable_id && !$parent) {
                abort(403, 'Unauthorized access to document.');
            }
            if ($parent && isset($parent->company_id) && $parent->company_id !== $user->company_id) {
                abort(403, 'Unauthorized access to document.');
            }
        }

        Storage::disk('public')->delete($document->file_path);
        $document->delete();
        return response()->json(['success' => true, 'message' => 'Document deleted.']);
    }

    public function downloadDocument(Document $document)
    {
        $parent = $document->documentable;
        $user = auth()->user();
        if ($user && !$user->isSuperAdmin()) {
            if ($document->company_id && $document->company_id !== $user->company_id) {
                abort(403, 'Unauthorized access to document.');
            }
            if ($document->documentable_id && !$parent) {
                abort(403, 'Unauthorized access to document.');
            }
            if ($parent && isset($parent->company_id) && $parent->company_id !== $user->company_id) {
                abort(403, 'Unauthorized access to document.');
            }
        }

        if (!Storage::disk('public')->exists($document->file_path)) {
            return redirect()->back()->withErrors(['error' => 'File not found.']);
        }
        return Storage::disk('public')->download($document->file_path, $document->file_name);
    }

    public function generateStorageInvoice(Request $request, $id)
    {
        $companyId = $this->getCompanyId(true);
        $shipping = $this->scopeTenant(WarehouseShipping::query(), $companyId)->findOrFail($id);

        $freeDays = (int) $request->input('free_days', \App\Services\WarehouseStorageBillingService::DEFAULT_FREE_DAYS);
        $dailyPalletRate = (float) $request->input('daily_pallet_rate', \App\Services\WarehouseStorageBillingService::DEFAULT_DAILY_PALLET_RATE);
        $palletCount = $request->filled('pallet_count') ? (float) $request->input('pallet_count') : null;
        $receiveDate = $request->input('receive_date');
        $inclusive = (bool) $request->input('inclusive', false);
        $explicitDays = $request->filled('storage_days') ? (int) $request->input('storage_days') : null;

        $receiving = null;
        if ($request->filled('receiving_id')) {
            $receiving = \App\Models\WarehouseReceiving::where('company_id', $companyId)->find($request->input('receiving_id'));
        }

        $service = app(\App\Services\WarehouseStorageBillingService::class);
        $invoice = $service->generateStorageInvoice(
            $shipping,
            $receiving,
            $freeDays,
            $dailyPalletRate,
            $palletCount,
            $receiveDate,
            $inclusive,
            $explicitDays
        );

        if (!$invoice) {
            return response()->json([
                'success' => false,
                'message' => 'No billable storage charges computed (e.g. within free days or zero pallets).',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Draft AR storage invoice generated successfully.',
            'invoice' => $invoice->load('lines'),
        ]);
    }
}
