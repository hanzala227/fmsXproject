<?php

namespace App\Http\Controllers;

use App\Models\AirBooking;
use App\Models\TradePartner;
use App\Models\Port;
use App\Models\Office;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AirBookingController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(AirBooking::query(), $companyId)->with([
            'customer', 'carrier', 'depPort', 'dstPort',
            'salesPerson', 'office', 'op', 'shipper', 'overseaAgent',
        ]);

        $this->applyFiltersToQuery($request, $query);

        if ($request->export === 'csv') {
            return $this->exportCsv($request, clone $query);
        }

        $bookings = $query->latest()->paginate(20);

        $users = \App\Models\User::when($companyId, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->orderBy('name')->get();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->orderBy('name')->get();
        $carriers = $this->scopeTenant(TradePartner::query(), $companyId)->whereIn('type', ['CR', 'CARRIER'])->orderBy('name')->get();

        if ($carriers->isEmpty()) $carriers = $tradePartners;

        return view('air-export.booking-list', compact('bookings', 'users', 'tradePartners', 'offices', 'carriers'));
    }

    protected function applyFiltersToQuery(Request $request, $query)
    {
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('booking_no', 'like', "%{$search}%")
                  ->orWhere('flight_no', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($q) => $q->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('carrier', fn($q) => $q->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('depPort', fn($q) => $q->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('dstPort', fn($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        $filters = [
            'filter_booking_no' => 'booking_no',
            'filter_carrier'    => 'carrier_id',
            'filter_customer'   => 'customer_id',
            'filter_office'     => 'office_id',
            'filter_flight_no'  => 'flight_no',
            'filter_dep_port'   => 'dep_port_id',
            'filter_dst_port'   => 'dst_port_id',
            'filter_status'     => 'status',
            'filter_op'         => 'op_id',
            'filter_sales'      => 'sales_person_id',
            'filter_shipper'    => 'shipper_id',
            'filter_oversea_agent' => 'oversea_agent_id',
            'filter_etd'        => 'etd',
            'filter_eta'        => 'eta',
        ];

        foreach ($filters as $param => $column) {
            if ($request->filled($param)) {
                $val = $request->get($param);
                if (str_contains($column, '_id')) {
                    $query->where($column, $val);
                } else {
                    $query->where($column, 'like', "%{$val}%");
                }
            }
        }
    }

    public function exportCsv(Request $request, $query = null)
    {
        if (!$query) {
            $query = AirBooking::with(['customer', 'carrier', 'depPort', 'dstPort', 'salesPerson', 'office', 'op']);
            $this->applyFiltersToQuery($request, $query);
        }

        $bookings = $query->latest()->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="air-bookings-' . date('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($bookings) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                'Booking No.', 'Booking Date', 'Customer', 'Carrier',
                'Flight No.', 'Departure Port', 'Destination Port',
                'ETD', 'ETA', 'Status', 'Office', 'OP', 'Sales',
            ]);

            foreach ($bookings as $b) {
                fputcsv($file, [
                    $b->booking_no,
                    $b->booking_date ? $b->booking_date->format('Y-m-d') : '',
                    $b->customer->name ?? '',
                    $b->carrier->name ?? '',
                    $b->flight_no,
                    $b->depPort->name ?? '',
                    $b->dstPort->name ?? '',
                    $b->etd ? $b->etd->format('Y-m-d') : '',
                    $b->eta ? $b->eta->format('Y-m-d') : '',
                    $b->status,
                    $b->office->code ?? '',
                    $b->op->name ?? '',
                    $b->salesPerson->name ?? '',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function bulkBlock(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:air_bookings,id']);
        AirBooking::whereIn('id', $request->ids)->update(['is_blocked' => true]);
        return response()->json(['success' => true, 'message' => count($request->ids) . ' booking(s) blocked.']);
    }

    public function bulkUnblock(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:air_bookings,id']);
        AirBooking::whereIn('id', $request->ids)->update(['is_blocked' => false]);
        return response()->json(['success' => true, 'message' => count($request->ids) . ' booking(s) unblocked.']);
    }

    public function create()
    {
        $offices = Office::where('is_active', true)->get();
        $tradePartners = TradePartner::all();
        $ports = Port::where('type', 'AIR')->orderByRaw("CASE WHEN code IN ('DAC', 'DXB', 'JFK', 'LHR', 'KHI') THEN 1 ELSE 2 END")->orderBy('name')->take(25)->get();
        $users = \App\Models\User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $packageUnits = \App\Models\PackageUnit::all();
        $incoterms = \App\Models\Incoterm::all();
        $airExports = \App\Models\AirExport::whereNotNull('mawb_no')->select('id', 'mawb_no', 'file_no')->get();
        $currentUser = auth()->user();
        $cargoTypes = ['GENERAL CARGO','DANGEROUS GOODS','PERISHABLE','VALUABLE CARGO'];
        $shipTypes = ['NORMAL','CONSOL','EXPRESS'];
        $quotations = \App\Models\Quotation::with(['customer', 'pol', 'pod', 'salesPerson', 'items', 'carrier'])->forModule('Air Export')->latest()->get();
        return view('air-export.new-booking', compact('offices', 'tradePartners', 'ports', 'users', 'packageUnits', 'incoterms', 'airExports', 'currentUser', 'cargoTypes', 'shipTypes', 'quotations'));
    }

    private function generateNextAirBookingNo(?int $companyId): string
    {
        $seq = (AirBooking::withTrashed()->max('id') ?? 0) + 1;
        do {
            $candidate = 'ABE-' . date('ymd') . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
            $exists = AirBooking::withTrashed()
                ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->where('booking_no', $candidate)
                ->exists();
            $seq++;
        } while ($exists);

        return $candidate;
    }

    public function store(Request $request)
    {
        $companyId = $this->getCompanyId();
        $submittedBookingNo = trim((string) $request->input('booking_no', ''));
        $isAutoGenerated = $submittedBookingNo !== '' && (bool) preg_match('/^ABE-\d{6}-\d{4,}$/', $submittedBookingNo);

        $bookingNoRules = ['nullable', 'string'];
        if ($submittedBookingNo !== '' && !$isAutoGenerated) {
            $bookingNoRules[] = Rule::unique('air_bookings', 'booking_no')->where('company_id', $companyId);
        }

        $validated = $request->validate([
            'booking_no'       => $bookingNoRules,
            'booking_date'     => 'required|date',
            'customer_id'      => 'nullable|exists:trade_partners,id',
            'carrier_id'       => 'nullable|exists:trade_partners,id',
            'flight_no'        => 'nullable|string|max:255',
            'dep_port_id'      => 'nullable|exists:ports,id',
            'dst_port_id'      => 'nullable|exists:ports,id',
            'etd'              => 'nullable|date',
            'eta'              => 'nullable|date',
            'status'           => 'required|in:OPEN,CONFIRMED,CANCELLED,COMPLETED',
            'office_id'        => 'nullable|exists:offices,id',
            'sales_person_id'  => 'nullable|exists:users,id',
            'oversea_agent_id' => 'nullable|exists:trade_partners,id',
            'shipper_id'       => 'nullable|exists:trade_partners,id',
            'incoterms_id'     => 'nullable|exists:incoterms,id',
            'cargo_type'       => 'nullable|string|max:100',
            'ship_type'        => 'nullable|string|max:100',
            'pkg_qty'          => 'nullable|numeric',
            'pkg_unit_id'      => 'nullable|exists:package_units,id',
            'gross_weight'     => 'nullable|numeric',
            'volume'           => 'nullable|numeric',
            'chargeable_weight'=> 'nullable|numeric',
            'wt_val_payment'   => 'nullable|string|max:10',
            'other_charges_payment' => 'nullable|string|max:10',
            'stackable'        => 'nullable|boolean',
            'handling_info'    => 'nullable|string',
            'pickup_delivery_instructions' => 'nullable|string',
            'op_id'            => 'nullable|exists:users,id',
            'mawb_reference'   => 'nullable|exists:air_exports,id',
        ]);

        if (!isset($validated['pkg_qty']) || $validated['pkg_qty'] === null) $validated['pkg_qty'] = 0;
        if (!isset($validated['gross_weight']) || $validated['gross_weight'] === null) $validated['gross_weight'] = 0;
        if (!isset($validated['volume']) || $validated['volume'] === null) $validated['volume'] = 0;
        if (!isset($validated['chargeable_weight']) || $validated['chargeable_weight'] === null) $validated['chargeable_weight'] = 0;

        // Sanctions compliance check
        $partnerIds = array_filter([
            $validated['customer_id'] ?? null,
            $validated['shipper_id'] ?? null,
            $validated['carrier_id'] ?? null,
            $validated['oversea_agent_id'] ?? null,
        ]);
        if (!empty($partnerIds)) {
            $partners = \App\Models\TradePartner::whereIn('id', $partnerIds)->get();
            foreach ($partners as $tp) {
                if ($tp->is_sanctioned || $tp->sanctions_status === 'FLAGGED') {
                    abort(422, "Regulatory Compliance Violation: Trade partner '{$tp->name}' is flagged on OFAC SDN / BIS Denied Parties list. Booking confirmation is prohibited by federal law.");
                }
            }
        }

        $booking = \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $companyId, $isAutoGenerated) {
            if (empty($validated['booking_no'])) {
                $validated['booking_no'] = $this->generateNextAirBookingNo($companyId);
            } elseif ($isAutoGenerated) {
                // Lock existing rows for this company to prevent concurrent duplicate auto-numbers
                $collision = AirBooking::withTrashed()
                    ->where('company_id', $companyId)
                    ->where('booking_no', $validated['booking_no'])
                    ->lockForUpdate()
                    ->exists();
                if ($collision) {
                    $validated['booking_no'] = $this->generateNextAirBookingNo($companyId);
                }
            }
            return AirBooking::create($validated);
        });

        return redirect()->route('air-bookings.edit', $booking->id)
            ->with('success', "Air Export Booking {$booking->booking_no} created successfully.");
    }

    public function edit($id)
    {
        $booking = AirBooking::findOrFail($id);
        $offices = Office::where('is_active', true)->get();
        $tradePartners = TradePartner::all();
        $ports = Port::where('type', 'AIR')->orderByRaw("CASE WHEN code IN ('DAC', 'DXB', 'JFK', 'LHR', 'KHI') THEN 1 ELSE 2 END")->orderBy('name')->take(25)->get();
        $users = \App\Models\User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $packageUnits = \App\Models\PackageUnit::all();
        $incoterms = \App\Models\Incoterm::all();
        $airExports = \App\Models\AirExport::whereNotNull('mawb_no')->select('id', 'mawb_no', 'file_no')->get();
        $currentUser = auth()->user();
        $quotations = \App\Models\Quotation::with(['customer', 'pol', 'pod', 'salesPerson', 'items', 'carrier'])->forModule('Air Export')->latest()->get();
        return view('air-export.new-booking', compact('booking', 'offices', 'tradePartners', 'ports', 'users', 'packageUnits', 'incoterms', 'airExports', 'currentUser', 'quotations'));
    }

    public function update(Request $request, $id)
    {
        $booking = AirBooking::findOrFail($id);
        $companyId = $booking->company_id ?: $this->getCompanyId();

        $validated = $request->validate([
            'booking_no'       => ['required', 'string', Rule::unique('air_bookings', 'booking_no')->where('company_id', $companyId)->ignore($booking->id)],
            'booking_date'     => 'required|date',
            'customer_id'      => 'nullable|exists:trade_partners,id',
            'carrier_id'       => 'nullable|exists:trade_partners,id',
            'flight_no'        => 'nullable|string|max:255',
            'dep_port_id'      => 'nullable|exists:ports,id',
            'dst_port_id'      => 'nullable|exists:ports,id',
            'etd'              => 'nullable|date',
            'eta'              => 'nullable|date',
            'status'           => 'required|in:OPEN,CONFIRMED,CANCELLED,COMPLETED',
            'office_id'        => 'nullable|exists:offices,id',
            'sales_person_id'  => 'nullable|exists:users,id',
            'oversea_agent_id' => 'nullable|exists:trade_partners,id',
            'shipper_id'       => 'nullable|exists:trade_partners,id',
            'incoterms_id'     => 'nullable|exists:incoterms,id',
            'cargo_type'       => 'nullable|string|max:100',
            'ship_type'        => 'nullable|string|max:100',
            'pkg_qty'          => 'nullable|numeric',
            'pkg_unit_id'      => 'nullable|exists:package_units,id',
            'gross_weight'     => 'nullable|numeric',
            'volume'           => 'nullable|numeric',
            'chargeable_weight'=> 'nullable|numeric',
            'wt_val_payment'   => 'nullable|string|max:10',
            'other_charges_payment' => 'nullable|string|max:10',
            'stackable'        => 'nullable|boolean',
            'handling_info'    => 'nullable|string',
            'pickup_delivery_instructions' => 'nullable|string',
            'op_id'            => 'nullable|exists:users,id',
            'mawb_reference'   => 'nullable|exists:air_exports,id',
        ]);

        if (!isset($validated['pkg_qty']) || $validated['pkg_qty'] === null) $validated['pkg_qty'] = 0;
        if (!isset($validated['gross_weight']) || $validated['gross_weight'] === null) $validated['gross_weight'] = 0;
        if (!isset($validated['volume']) || $validated['volume'] === null) $validated['volume'] = 0;
        if (!isset($validated['chargeable_weight']) || $validated['chargeable_weight'] === null) $validated['chargeable_weight'] = 0;

        $booking->update($validated);

        return redirect()->route('air-bookings.edit', $booking->id)
            ->with('success', 'Air Export Booking updated successfully.');
    }

    public function destroy($id)
    {
        $booking = AirBooking::findOrFail($id);

        if (in_array(strtoupper($booking->status), ['CONFIRMED', 'COMPLETED', 'CANCELLED'])) {
            $msg = "Prohibited: Confirmed or approved air bookings cannot be deleted. Only an administrator may cancel a booking with a valid reason.";
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->route('air-bookings.index')->with('error', $msg);
        }

        $booking->delete();
        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Open booking deleted.']);
        }
        return redirect()->route('air-bookings.index')
            ->with('success', 'Open Air Export Booking deleted successfully.');
    }

    /**
     * Admin-only: Cancel an approved or confirmed air booking with mandatory reason.
     */
    public function cancel(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || (!$user->isAdmin() && !$user->isSuperAdmin())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Only an Administrator may cancel confirmed air bookings.'
            ], 403);
        }

        $request->validate([
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'reason.required' => 'A valid cancellation reason is mandatory.',
            'reason.min' => 'Cancellation reason must be at least 5 characters.',
        ]);

        $booking = AirBooking::findOrFail($id);

        if ($booking->status === 'CANCELLED') {
            return response()->json(['success' => false, 'message' => 'This booking is already cancelled.'], 422);
        }

        DB::transaction(function () use ($booking, $request, $user) {
            $oldValues = $booking->only(['status']);

            $booking->update([
                'status' => 'CANCELLED',
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $request->input('reason'),
            ]);

            ActivityLog::create([
                'company_id' => $booking->company_id,
                'user_id' => $user->id,
                'action' => 'booking_cancelled',
                'description' => "Air Booking {$booking->booking_no} cancelled by Administrator. Reason: " . $request->input('reason'),
                'model_type' => AirBooking::class,
                'model_id' => $booking->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'old_values' => $oldValues,
                'new_values' => $booking->fresh()->only(['status', 'cancellation_reason', 'cancelled_at', 'cancelled_by']),
            ]);
        });

        if ($request->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Air Booking {$booking->booking_no} cancelled successfully.",
                'booking' => $booking->fresh(),
            ]);
        }

        return redirect()->back()->with('success', "Air Booking {$booking->booking_no} cancelled successfully.");
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:air_bookings,id']);

        $blockedCount = AirBooking::whereIn('id', $request->ids)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED', 'CANCELLED'])
            ->count();

        if ($blockedCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Prohibited: {$blockedCount} of the selected booking(s) are confirmed/approved and cannot be deleted. Only an administrator may cancel them."
            ], 403);
        }

        AirBooking::whereIn('id', $request->ids)->delete();
        return response()->json(['success' => true, 'message' => count($request->ids) . ' open booking(s) deleted.']);
    }

    public function bulkChangeSales(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:air_bookings,id', 'sales_person_id' => 'required|exists:users,id']);
        AirBooking::whereIn('id', $data['ids'])->update(['sales_person_id' => $data['sales_person_id']]);
        return response()->json(['success' => true, 'message' => count($data['ids']) . ' booking(s) sales changed.']);
    }

    public function bulkChangeOp(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:air_bookings,id', 'op_id' => 'required|exists:users,id']);
        AirBooking::whereIn('id', $data['ids'])->update(['op_id' => $data['op_id']]);
        return response()->json(['success' => true, 'message' => count($data['ids']) . ' booking(s) OP changed.']);
    }

    public function updateColor(Request $request, $id)
    {
        $booking = AirBooking::findOrFail($id);
        $request->validate(['color' => 'nullable|string|max:20']);
        $booking->update(['color' => $request->color]);
        return response()->json(['success' => true]);
    }

    public function toggleLock(Request $request, $id)
    {
        $booking = AirBooking::findOrFail($id);
        $request->validate(['is_locked' => 'required|boolean']);
        $booking->update(['is_locked' => $request->is_locked]);
        return response()->json([
            'success' => true, 
            'message' => 'Booking ' . ($request->is_locked ? 'locked' : 'unlocked') . ' successfully',
            'is_locked' => $request->is_locked
        ]);
    }

    public function bulkConvert(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:air_bookings,id']);
        $bookings = AirBooking::whereIn('id', $request->ids)->get();
        $converted = 0;
        $failed = 0;
        $errors = [];
        
        foreach ($bookings as $b) {
            try {
                // Generate unique file_no based on booking_no with timestamp to avoid duplicates
                $fileNo = $b->booking_no;
                
                // Check if file_no already exists, if so add a suffix
                $suffix = 1;
                while (\App\Models\AirExport::where('file_no', $fileNo)->exists()) {
                    $fileNo = $b->booking_no . '-' . $suffix;
                    $suffix++;
                }
                
                $data = [
                    'file_no' => $fileNo,
                    'mawb_no' => $b->booking_no, // Use booking_no as MAWB
                    'booking_no' => $b->booking_no,
                    'post_date' => now(),
                    'office_id' => $b->office_id,
                    'op_id' => $b->op_id,
                    'oversea_agent_id' => $b->oversea_agent_id,
                    'carrier_id' => $b->carrier_id,
                    'flight_no' => $b->flight_no,
                    'dep_port_id' => $b->dep_port_id,
                    'dst_port_id' => $b->dst_port_id,
                    'etd' => $b->etd,
                    'eta' => $b->eta,
                    'pkg_qty' => $b->pkg_qty ?? 0,
                    'pkg_unit_id' => $b->pkg_unit_id,
                    'gross_weight' => $b->gross_weight ?? 0,
                    'chargeable_weight' => $b->chargeable_weight ?? 0,
                    'volume' => $b->volume ?? 0,
                    'shipper_id' => $b->shipper_id,
                    'freight_term' => $b->wt_val_payment ?? null,
                    'is_ecommerce' => false,
                    'cargo_type' => $b->cargo_type,
                    'ship_type' => $b->ship_type,
                ];
                
                \App\Models\AirExport::create($data);
                $converted++;
            } catch (\Exception $e) {
                $failed++;
                $errors[] = "Booking {$b->booking_no}: " . $e->getMessage();
            }
        }
        
        if ($converted > 0 && $failed === 0) {
            return response()->json([
                'success' => true, 
                'message' => $converted . ' booking(s) converted to shipment successfully.'
            ]);
        } elseif ($converted > 0 && $failed > 0) {
            return response()->json([
                'success' => true, 
                'message' => $converted . ' booking(s) converted, ' . $failed . ' failed. ' . implode('; ', array_slice($errors, 0, 3))
            ]);
        } else {
            return response()->json([
                'success' => false, 
                'message' => 'Conversion failed: ' . implode('; ', array_slice($errors, 0, 3))
            ], 422);
        }
    }

    // ==================== ACCOUNTING TAB ====================

    public function accounting($id)
    {
        $booking = AirBooking::findOrFail($id);
        $currencies = \App\Models\Currency::all();
        $tradePartners = \App\Models\TradePartner::all();
        $users = \App\Models\User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $chargeCodes = \App\Models\ChargeCode::all();
        $currentUser = auth()->user();
        return view('air-export.booking-accounting', compact('booking', 'currencies', 'tradePartners', 'users', 'chargeCodes', 'currentUser'));
    }

    public function getCharges($id)
    {
        $booking = AirBooking::findOrFail($id);
        $charges = $booking->charges()->with('currency')->latest()->get();
        return response()->json($charges);
    }

    public function addCharge(Request $request, $id)
    {
        $booking = AirBooking::findOrFail($id);
        $data = $request->validate([
            'type' => 'required|in:AR,AP,DC_NOTE',
            'charge_code' => 'required|string|max:50',
            'charge_name' => 'nullable|string|max:255',
            'rate' => 'nullable|numeric',
            'qty' => 'nullable|numeric',
            'amount' => 'nullable|numeric',
            'currency_id' => 'nullable|exists:currencies,id',
            'pc' => 'nullable|string|max:20',
            'vendor_id' => 'nullable|exists:trade_partners,id',
            'bill_to_id' => 'nullable|exists:trade_partners,id',
            'remark' => 'nullable|string|max:500',
        ]);
        $data['chargeable_type'] = get_class($booking);
        $data['chargeable_id'] = $booking->id;
        $charge = \App\Models\Charge::create($data);
        $charge->load('currency');
        return response()->json(['success' => true, 'charge' => $charge]);
    }

    public function updateBookingCharge(Request $request, $chargeId)
    {
        $charge = \App\Models\Charge::findOrFail($chargeId);
        $data = $request->validate([
            'charge_code' => 'nullable|string|max:50',
            'charge_name' => 'nullable|string|max:255',
            'rate' => 'nullable|numeric',
            'qty' => 'nullable|numeric',
            'amount' => 'nullable|numeric',
            'currency_id' => 'nullable|exists:currencies,id',
            'pc' => 'nullable|string|max:20',
            'vendor_id' => 'nullable|exists:trade_partners,id',
            'bill_to_id' => 'nullable|exists:trade_partners,id',
            'remark' => 'nullable|string|max:500',
        ]);
        $charge->update($data);
        $charge->load('currency');
        return response()->json(['success' => true, 'charge' => $charge]);
    }

    public function deleteBookingCharge($chargeId)
    {
        $charge = \App\Models\Charge::findOrFail($chargeId);
        $charge->delete();
        return response()->json(['success' => true]);
    }

    public function deleteAllBookingCharges($id)
    {
        $booking = AirBooking::findOrFail($id);
        $booking->charges()->delete();
        return response()->json(['success' => true]);
    }

    // ==================== STATUS TAB ====================

    public function status($id)
    {
        $booking = AirBooking::findOrFail($id);
        $users = \App\Models\User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get();
        $currentUser = auth()->user();
        return view('air-export.booking-status', compact('booking', 'users', 'currentUser'));
    }

    public function getBookingHistory($id)
    {
        $booking = AirBooking::findOrFail($id);
        $logs = $booking->statusLogs()->with('user')->latest()->get()->map(function ($log) use ($booking) {
            $eventTime = $log->event_time ?: $log->created_at;
            $userName = $log->user ? $log->user->name : 'System';
            return [
                'id' => $log->id,
                'status_code' => $log->status_code,
                'action' => $log->status_name ?? $log->action,
                'details' => $log->details,
                'user' => $userName,
                'user_initials' => $log->user ? strtoupper(substr($userName, 0, 1)) : 'S',
                'event_time' => $eventTime ? $eventTime->format('m-d-Y') : '',
                'time' => $eventTime ? $eventTime->format('h:i A') : '',
                'event_datetime' => $eventTime ? $eventTime->format('Y-m-d H:i:s') : '',
                'created_at' => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : '',
                'booking_no' => $booking->booking_no,
                'office' => $booking->office ? $booking->office->name : '',
            ];
        });
        return response()->json($logs);
    }

    public function saveBookingStatus(Request $request, $id)
    {
        $booking = AirBooking::findOrFail($id);
        $user = auth()->user();

        if ($request->has('op_id')) {
            $booking->update(['op_id' => $request->op_id]);
        }
        if ($request->has('sales_person_id')) {
            $booking->update(['sales_person_id' => $request->sales_person_id]);
        }
        if ($request->has('status_code') && in_array($request->status_code, ['OPEN','CONFIRMED','CANCELLED','COMPLETED','BLOCKED'])) {
            $booking->update(['status' => $request->status_code]);
        }

        $booking->statusLogs()->create([
            'shipment_type' => get_class($booking),
            'shipment_id' => $booking->id,
            'status_code' => $request->status_code ?? 'STATUS_UPDATE',
            'status_name' => $request->status_name ?? 'Status Updated',
            'details' => $request->details ?? ($request->internal_message ?? ''),
            'user_id' => $user ? $user->id : null,
            'event_time' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Status updated.']);
    }
}
