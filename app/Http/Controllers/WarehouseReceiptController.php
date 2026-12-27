<?php

namespace App\Http\Controllers;

use App\Models\WarehouseReceipt;
use App\Models\WarehouseReceiptItem;
use App\Models\Office;
use App\Models\TradePartner;
use App\Models\User;
use App\Models\Document;
use App\Http\Requests\StoreWarehouseReceiptRequest;
use App\Http\Requests\UpdateWarehouseReceiptRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WarehouseReceiptController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(WarehouseReceipt::query(), $companyId)->with(['warehouse', 'customer', 'shipper', 'consignee', 'office', 'operator']);

        $this->applyFiltersToQuery($query, $request);

        $sortField = $request->get('sort', 'created_at');
        $sortDir = $request->get('dir', 'desc');
        $allowedSorts = ['receipt_no', 'receipt_date', 'tracking_no', 'cargo_type', 'created_at'];
        if (!in_array($sortField, $allowedSorts)) $sortField = 'created_at';
        if (!in_array($sortDir, ['asc', 'desc'])) $sortDir = 'desc';

        $receipts = $query->orderBy($sortField, $sortDir)->paginate(20)->withQueryString();

        return view('warehouse.receipts.list', compact('receipts'));
    }

    private function applyFiltersToQuery($query, Request $request)
    {
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_no', 'like', "%{$search}%")
                  ->orWhere('tracking_no', 'like', "%{$search}%")
                  ->orWhere('commodity', 'like', "%{$search}%")
                  ->orWhere('location_code', 'like', "%{$search}%")
                  ->orWhere('carrier_name', 'like', "%{$search}%")
                  ->orWhere('po_no', 'like', "%{$search}%")
                  ->orWhere('check_no', 'like', "%{$search}%")
                  ->orWhereHas('shipper', fn($sq) => $sq->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('consignee', fn($sq) => $sq->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('customer', fn($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('filter_receipt_no')) {
            $query->where('receipt_no', 'like', "%{$request->filter_receipt_no}%");
        }
        if ($request->filled('filter_date')) {
            $query->where('receipt_date', 'like', "%{$request->filter_date}%");
        }
        if ($request->filled('filter_tracking')) {
            $query->where('tracking_no', 'like', "%{$request->filter_tracking}%");
        }
        if ($request->filled('filter_shipper')) {
            $query->whereHas('shipper', fn($q) => $q->where('name', 'like', "%{$request->filter_shipper}%"));
        }
        if ($request->filled('filter_consignee')) {
            $query->whereHas('consignee', fn($q) => $q->where('name', 'like', "%{$request->filter_consignee}%"));
        }
        if ($request->filled('filter_customer')) {
            $query->whereHas('customer', fn($q) => $q->where('name', 'like', "%{$request->filter_customer}%"));
        }
        if ($request->filled('filter_cargo_type')) {
            $query->where('cargo_type', 'like', "%{$request->filter_cargo_type}%");
        }
        if ($request->filled('filter_office')) {
            $query->whereHas('office', fn($q) => $q->where('code', 'like', "%{$request->filter_office}%"));
        }

        return $query;
    }

    public function create()
    {
        $companyId = $this->getCompanyId(false);
        $warehouses = $this->scopeTenant(TradePartner::query(), $companyId)->where(function($q) {
            $q->whereIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])
              ->orWhereJsonContains('popup_tips->warehouse', true);
        })->get();
        $customers = $this->scopeTenant(TradePartner::query(), $companyId)->whereIn('type', ['CS', 'CLIENT'])->get();
        $shippers = $this->scopeTenant(TradePartner::query(), $companyId)->get();
        $consignees = $this->scopeTenant(TradePartner::query(), $companyId)->get();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->get();
        $users = User::when($companyId, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $packageUnits = \App\Models\PackageUnit::all();
        $currencies = \App\Models\Currency::all();

        $nextNo = '';

        return view('warehouse.receipts.create', compact(
            'warehouses', 'customers', 'shippers', 'consignees',
            'offices', 'users', 'packageUnits', 'nextNo', 'currencies'
        ));
    }

    public function store(StoreWarehouseReceiptRequest $request)
    {
        $companyId = $this->getCompanyId(true);
        $data = $request->validated();
        $data['company_id'] = $companyId;
        $data['is_hazardous'] = $request->boolean('is_hazardous');
        $data['is_heat_treated'] = $request->boolean('is_heat_treated');

        // Auto-generate receipt_no if requested or empty (atomic, on save)
        if ($request->input('auto_gen') === '1' || empty($data['receipt_no'])) {
            $data['receipt_no'] = \App\Services\DocumentSequenceService::generateNumber('WR', WarehouseReceipt::class, 'receipt_no', $companyId);
        }

        // Save charges and memos as JSON
        if ($request->filled('charges_json')) {
            $data['charges_data'] = json_decode($request->input('charges_json'), true);
        }
        if ($request->filled('memos_json')) {
            $data['memos_data'] = json_decode($request->input('memos_json'), true);
        }

        DB::beginTransaction();
        try {
            $receipt = WarehouseReceipt::create($data);

            // Save receipt items
            if ($request->filled('items_json')) {
                $items = json_decode($request->input('items_json'), true) ?? [];
                foreach ($items as $itemData) {
                    if (!empty($itemData['pkg_qty'])) {
                        $receipt->items()->create($this->normalizeItemData($itemData));
                    }
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'receipt' => $receipt, 'message' => 'Warehouse Receipt created successfully.']);
            }

            if ($request->input('save_action') === 'save_new') {
                return redirect()->route('warehouse.receipts.create')
                    ->with('success', 'Warehouse Receipt created successfully.');
            }

            return redirect()->route('warehouse.receipts.edit', $receipt->id)
                ->with('success', 'Warehouse Receipt created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            $safeMsg = \App\Services\SafeError::message($e, 'Failed to create warehouse receipt.');
            return redirect()->back()->withInput()->withErrors(['error' => $safeMsg]);
        }
    }

    public function show($id)
    {
        $receipt = WarehouseReceipt::with(['customer', 'shipper', 'consignee', 'office', 'operator', 'items', 'documents'])->findOrFail($id);

        if (request()->wantsJson() || request()->is('api/*')) {
            return response()->json([
                'success' => true,
                'data' => $receipt
            ]);
        }

        return redirect()->route('warehouse.receipts.edit', $receipt->id);
    }

    public function edit($id)
    {
        $companyId = $this->getCompanyId(false);
        $receipt = $this->scopeTenant(WarehouseReceipt::query(), $companyId)->with(['items', 'documents.uploader'])->findOrFail($id);
        $docData = $receipt->documents->map(fn($d) => [
            'id' => $d->id,
            'file_name' => $d->file_name,
            'file_extension' => $d->file_extension,
            'file_size' => $d->file_size,
            'uploader_name' => $d->uploader->name ?? 'N/A',
            'created_at' => $d->created_at?->format('Y-m-d') ?? '',
        ])->values()->toArray();
        $memoData = $receipt->memos_data ?? [];
        $warehouses = $this->scopeTenant(TradePartner::query(), $companyId)->where(function($q) {
            $q->whereIn('type', ['WH', 'CF', 'CY', 'WAREHOUSE', 'CFS'])
              ->orWhereJsonContains('popup_tips->warehouse', true);
        })->get();
        $customers = $this->scopeTenant(TradePartner::query(), $companyId)->whereIn('type', ['CS', 'CLIENT'])->get();
        $shippers = $this->scopeTenant(TradePartner::query(), $companyId)->get();
        $consignees = $this->scopeTenant(TradePartner::query(), $companyId)->get();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->get();
        $users = User::when($companyId, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $packageUnits = \App\Models\PackageUnit::all();
        $currencies = \App\Models\Currency::all();

        return view('warehouse.receipts.create', compact(
            'receipt', 'warehouses', 'customers', 'shippers', 'consignees',
            'offices', 'users', 'packageUnits', 'docData', 'memoData', 'currencies'
        ));
    }

    public function update(UpdateWarehouseReceiptRequest $request, $id)
    {
        $companyId = $this->getCompanyId(true);
        $receipt = $this->scopeTenant(WarehouseReceipt::query(), $companyId)->findOrFail($id);
        $data = $request->validated();
        unset($data['company_id']);
        $data['is_hazardous'] = $request->boolean('is_hazardous');
        $data['is_heat_treated'] = $request->boolean('is_heat_treated');

        // Auto-generate receipt_no if requested or empty (atomic, on save)
        if ($request->input('auto_gen') === '1' || empty($data['receipt_no'])) {
            $data['receipt_no'] = \App\Services\DocumentSequenceService::generateNumber('WR', WarehouseReceipt::class, 'receipt_no', $companyId);
        }

        // Save charges and memos as JSON
        if ($request->filled('charges_json')) {
            $data['charges_data'] = json_decode($request->input('charges_json'), true);
        }
        if ($request->filled('memos_json')) {
            $data['memos_data'] = json_decode($request->input('memos_json'), true);
        }

        DB::beginTransaction();
        try {
            $receipt->update($data);

            // Replace items: delete old, insert new
            if ($request->filled('items_json')) {
                $receipt->items()->delete();
                $items = json_decode($request->input('items_json'), true) ?? [];
                foreach ($items as $itemData) {
                    if (!empty($itemData['pkg_qty'])) {
                        $receipt->items()->create($this->normalizeItemData($itemData));
                    }
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'receipt' => $receipt, 'message' => 'Warehouse Receipt updated successfully.']);
            }

            if ($request->input('save_action') === 'save_new') {
                return redirect()->route('warehouse.receipts.create')
                    ->with('success', 'Warehouse Receipt updated successfully.');
            }

            return redirect()->route('warehouse.receipts.edit', $receipt->id)
                ->with('success', 'Warehouse Receipt updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            $safeMsg = \App\Services\SafeError::message($e, 'Failed to update warehouse receipt.');
            return redirect()->back()->withInput()->withErrors(['error' => $safeMsg]);
        }
    }

    public function destroy($id)
    {
        $companyId = $this->getCompanyId(true);
        $receipt = $this->scopeTenant(WarehouseReceipt::query(), $companyId)->findOrFail($id);
        $receipt->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Warehouse Receipt deleted successfully.']);
        }

        return redirect()->route('warehouse.receipts.index')
            ->with('success', 'Warehouse Receipt deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $companyId = $this->getCompanyId(true);
        $ids = $request->input('ids', []);
        if (empty($ids)) {
            return response()->json(['success' => false, 'message' => 'No records selected.']);
        }
        $this->scopeTenant(WarehouseReceipt::query(), $companyId)->whereIn('id', $ids)->delete();
        return response()->json(['success' => true, 'message' => count($ids) . ' receipt(s) deleted successfully.']);
    }

    public function updateColor(Request $request, $id)
    {
        $companyId = $this->getCompanyId(true);
        $receipt = $this->scopeTenant(WarehouseReceipt::query(), $companyId)->findOrFail($id);
        $receipt->update(['color' => $request->input('color', null)]);
        return response()->json(['success' => true, 'message' => 'Status color updated.']);
    }

    public function exportCsv(Request $request)
    {
        $query = WarehouseReceipt::with(['warehouse', 'customer', 'shipper', 'consignee', 'office', 'operator']);
        $this->applyFiltersToQuery($query, $request);

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="warehouse-receipts-' . date('Y-m-d') . '.csv"',
            'Cache-Control'       => 'no-cache, no-store, must-revalidate',
        ];

        $callback = function () use ($query) {
            if (ob_get_level()) { ob_end_flush(); }
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($handle, [
                'Receipt No', 'Received Date', 'Truck B/L', 'Shipper', 'Consignee',
                'Customer', 'Cargo Type', 'Commodity', 'Location', 'Carrier',
                'Office', 'Hazmat', 'Heat Treated', 'Freight Charge', 'Freight Amount', 'Check No'
            ]);

            $query->orderBy('receipt_no')->chunk(200, function ($chunk) use ($handle) {
                foreach ($chunk as $r) {
                    fputcsv($handle, [
                        $r->receipt_no,
                        $r->receipt_date ? $r->receipt_date->format('Y-m-d H:i') : '',
                        $r->tracking_no,
                        $r->shipper->name ?? '',
                        $r->consignee->name ?? '',
                        $r->customer->name ?? '',
                        $r->cargo_type,
                        $r->commodity,
                        $r->location_code,
                        $r->carrier_name,
                        $r->office->code ?? '',
                        $r->is_hazardous ? 'Yes' : 'No',
                        $r->is_heat_treated ? 'Yes' : 'No',
                        $r->freight_charge_type,
                        $r->freight_amount,
                        $r->check_no,
                    ]);
                }
                flush();
            });

            fclose($handle);
        };

        return response()->streamDownload($callback, 'warehouse-receipts-' . date('Y-m-d') . '.csv', $headers);
    }

    public function uploadDocument(Request $request, WarehouseReceipt $warehouse_receipt)
    {
        $request->validate(['file' => 'required|file|max:10240']);

        $file = $request->file('file');
        $path = $file->store('documents/receipts', 'public');

        $document = $warehouse_receipt->documents()->create([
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

    /**
     * Create an invoice reference from selected charges (JSON-stored charges).
     */
    public function createInvoiceFromCharges(Request $request, $id)
    {
        $companyId = $this->getCompanyId(true);
        $receipt = $this->scopeTenant(WarehouseReceipt::query(), $companyId)->findOrFail($id);

        $charges = is_array($receipt->charges_data) ? $receipt->charges_data : [];
        if (empty($charges)) {
            return response()->json(['success' => false, 'message' => 'No charges found. Please add charges and save first.'], 400);
        }

        // Billing type (INV/DN/CN): accept from request, else default by local vs overseas billing rule
        $requestedType = strtoupper(trim((string) $request->input('type', '')));
        $allowedTypes = ['INV', 'DN', 'CN'];

        $ids = $request->input('ids', []);
        $selectedIndices = [];
        if (is_array($ids) && count($ids) > 0) {
            foreach ($ids as $i) {
                if (isset($charges[$i])) {
                    $selectedIndices[] = (int) $i;
                }
            }
        } else {
            // default: all uninvoiced
            foreach ($charges as $i => $c) {
                $inv = $c['inv_no'] ?? '';
                if ($inv === '' || $inv === '-' || $inv === null) {
                    $selectedIndices[] = $i;
                }
            }
        }

        if (empty($selectedIndices)) {
            // already invoiced?
            $existing = null;
            foreach ($charges as $c) {
                if (!empty($c['inv_no']) && $c['inv_no'] !== '-') { $existing = $c['inv_no']; break; }
            }
            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Charges are already invoiced (' . $existing . ').',
                    'invoice_no' => $existing,
                ]);
            }
            return response()->json(['success' => false, 'message' => 'No charges selected.'], 400);
        }

        // Check already invoiced among selected
        foreach ($selectedIndices as $i) {
            $inv = $charges[$i]['inv_no'] ?? '';
            if ($inv !== '' && $inv !== '-' && $inv !== null) {
                return response()->json(['success' => false, 'message' => 'Selected charge(s) are already invoiced (' . $inv . ').'], 400);
            }
        }

        // Invoice currency picked in the window (USD or BDT). Empty means use the charge currency.
        $requestedCurrency = strtoupper(trim((string) $request->input('currency', '')));
        if (!in_array($requestedCurrency, ['USD', 'BDT'], true)) {
            $requestedCurrency = '';
        }

        // Determine document type (INV/DN/CN) by local vs overseas billing rule if not supplied
        if (!in_array($requestedType, $allowedTypes, true)) {
            // Default by local vs overseas billing rule, using the first selected charge (matches ocean/air auto-type)
            $firstIdx = $selectedIndices[0] ?? null;
            $pr = strtoupper(trim((string) ($firstIdx !== null ? ($charges[$firstIdx]['pr'] ?? 'REC') : 'REC')));
            $curr = $requestedCurrency !== ''
                ? $requestedCurrency
                : strtoupper(trim((string) ($firstIdx !== null ? ($charges[$firstIdx]['currency'] ?? 'USD') : 'USD')));
            if ($pr === 'PAY') {
                $requestedType = 'CN';
            } elseif ($curr === 'USD') {
                $requestedType = 'DN';
            } else {
                $requestedType = 'INV';
            }
        }

        $invNo = 'WR' . sprintf('%06d', $receipt->id) . '-' . date('Ymd');
        foreach ($selectedIndices as $i) {
            $charges[$i]['inv_no'] = $invNo;
            $charges[$i]['doc_type'] = $requestedType;
            if ($requestedCurrency !== '') {
                $charges[$i]['invoice_currency'] = $requestedCurrency;
            }
            $charges[$i]['financial_date'] = $charges[$i]['financial_date'] ?? date('Y-m-d');
        }

        $receipt->charges_data = $charges;
        $receipt->save();

        return response()->json([
            'success' => true,
            'invoice_no' => $invNo,
            'doc_type' => $requestedType,
            'message' => 'Created invoice ' . $invNo . ' (' . $requestedType . ') for ' . count($selectedIndices) . ' charge(s).',
        ]);
    }

    /**
     * Generate next receipt number (AJAX)
     */
    public function generateReceiptNo()
    {
        $companyId = $this->getCompanyId(false) ?? auth()->user()?->company_id ?? 1;
        $nextNo = \App\Services\DocumentSequenceService::generateNumber('WR', WarehouseReceipt::class, 'receipt_no', $companyId);
        return response()->json(['receipt_no' => $nextNo]);
    }

    /**
     * Normalize item data with strict CBM, CFT, and imperial weight formulas.
     */
    private function normalizeItemData(array $itemData): array
    {
        $qty = (float) ($itemData['pkg_qty'] ?? 0);
        $length = (float) ($itemData['length'] ?? ($itemData['length_cm'] ?? 0));
        $width  = (float) ($itemData['width'] ?? ($itemData['width_cm'] ?? 0));
        $height = (float) ($itemData['height'] ?? ($itemData['height_cm'] ?? 0));

        $cbm = (float) ($itemData['volume_cbm'] ?? 0);
        if ($cbm <= 0 && $length > 0 && $width > 0 && $height > 0) {
            $cbm = round(($length * $width * $height * ($qty > 0 ? $qty : 1)) / 1000000, 4);
        }

        $cft = (float) ($itemData['volume_cft'] ?? 0);
        if ($cft <= 0 && $cbm > 0) {
            $cft = round($cbm * 35.3147, 4);
        }

        $weightKg = (float) ($itemData['weight_kg'] ?? 0);
        $weightLbs = (float) ($itemData['weight_lbs'] ?? 0);
        if ($weightLbs <= 0 && $weightKg > 0) {
            $weightLbs = round($weightKg * 2.20462, 2);
        } elseif ($weightKg <= 0 && $weightLbs > 0) {
            $weightKg = round($weightLbs / 2.20462, 2);
        }

        $actWeightKg = (float) ($itemData['act_weight_kg'] ?? 0);
        $actWeightLbs = (float) ($itemData['act_weight_lbs'] ?? 0);
        if ($actWeightLbs <= 0 && $actWeightKg > 0) {
            $actWeightLbs = round($actWeightKg * 2.20462, 2);
        } elseif ($actWeightKg <= 0 && $actWeightLbs > 0) {
            $actWeightKg = round($actWeightLbs / 2.20462, 2);
        }

        return [
            'length_cm' => $length ?: null,
            'width_cm' => $width ?: null,
            'height_cm' => $height ?: null,
            'dimension' => !empty($itemData['dimension']) ? $itemData['dimension'] : null,
            'pkg_qty' => $qty,
            'unit' => !empty($itemData['unit']) ? $itemData['unit'] : null,
            'sku_po' => !empty($itemData['sku_po']) ? $itemData['sku_po'] : null,
            'pallet_qty' => $itemData['pallet_qty'] ?? 0,
            'weight_kg' => $weightKg,
            'weight_lbs' => $weightLbs,
            'volume_cbm' => $cbm,
            'volume_cft' => $cft,
            'act_weight_kg' => $actWeightKg,
            'act_weight_lbs' => $actWeightLbs,
            'item_date' => !empty($itemData['item_date']) ? $itemData['item_date'] : null,
        ];
    }
}
