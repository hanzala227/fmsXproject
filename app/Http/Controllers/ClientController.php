<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use Illuminate\Http\Request;
use App\Models\AirImport;
use App\Models\AirExport;
use App\Models\Invoice;
use App\Models\OceanImport;
use App\Models\OceanExport;

class ClientController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $loggedInUser = auth()->user();

        $companyId = $loggedInUser->company_id;
        $customerId = $loggedInUser->trade_partner_id;

        if (!$customerId) {
            $airImports = collect();
            $airExports = collect();
            $oceanImports = collect();
            $oceanExports = collect();
            $allShipments = collect();
            $recentShipments = collect();
            $upcomingShipments = collect();
            $totalShipments = 0;
            $inTransit = 0;
            $arrived = 0;
            $delivered = 0;
            $pending = 0;
            $shipmentStatus = [
                'inTransit' => 0,
                'arrived'   => 0,
                'delivered' => 0,
                'pending'   => 0,
            ];
            $invoices = collect();
            $totalInvoices = 0;
            $totalOutstanding = 0;
            $paidInvoices = 0;
            $dueInvoices = 0;

            return view('client.clientdashboard', compact(
                'loggedInUser',
                'airImports',
                'airExports',
                'oceanImports',
                'oceanExports',
                'allShipments',
                'recentShipments',
                'upcomingShipments',
                'totalShipments',
                'inTransit',
                'arrived',
                'delivered',
                'pending',
                'shipmentStatus',
                'invoices',
                'totalInvoices',
                'totalOutstanding',
                'paidInvoices',
                'dueInvoices'
            ));
        }

        $filterClosure = function ($q) use ($customerId) {
            $q->where('dm_customer_id', $customerId)
              ->orWhere('dm_shipper_id', $customerId)
              ->orWhere('dm_consignee_id', $customerId);
        };

        /*
        |--------------------------------------------------------------------------
        | AIR IMPORT
        |--------------------------------------------------------------------------
        */

        $airImports = AirImport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['depPort', 'dstPort', 'carrier'])
            ->latest()
            ->get();


        /*
        |--------------------------------------------------------------------------
        | AIR EXPORT
        |--------------------------------------------------------------------------
        */

        $airExports = AirExport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['depPort', 'dstPort', 'carrier'])
            ->latest()
            ->get();


        /*
        |--------------------------------------------------------------------------
        | OCEAN IMPORT
        |--------------------------------------------------------------------------
        */

        $oceanImports = OceanImport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['portOfLoading', 'portOfDischarge', 'vessel', 'carrier'])
            ->latest()
            ->get();


        /*
        |--------------------------------------------------------------------------
        | OCEAN EXPORT
        |--------------------------------------------------------------------------
        */

        $oceanExports = OceanExport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['portOfLoading', 'portOfDischarge', 'vessel', 'carrier'])
            ->latest()
            ->get();


        /*
        |--------------------------------------------------------------------------
        | MERGE ALL SHIPMENTS
        |--------------------------------------------------------------------------
        */

        $allShipments = collect();

        foreach ($airImports as $shipment) {
            $shipment->shipment_mode = 'Air Import';
            if (empty($shipment->status)) $shipment->status = 'In Transit';
            $allShipments->push($shipment);
        }

        foreach ($airExports as $shipment) {
            $shipment->shipment_mode = 'Air Export';
            if (empty($shipment->status)) $shipment->status = 'In Transit';
            $allShipments->push($shipment);
        }

        foreach ($oceanImports as $shipment) {
            $shipment->shipment_mode = 'Ocean Import';
            if (empty($shipment->status)) $shipment->status = 'In Transit';
            $allShipments->push($shipment);
        }

        foreach ($oceanExports as $shipment) {
            $shipment->shipment_mode = 'Ocean Export';
            if (empty($shipment->status)) $shipment->status = 'In Transit';
            $allShipments->push($shipment);
        }


        /*
        |--------------------------------------------------------------------------
        | SORT ALL SHIPMENTS
        |--------------------------------------------------------------------------
        */

        $allShipments = $allShipments
            ->sortByDesc('created_at')
            ->values();


        /*
        |--------------------------------------------------------------------------
        | RECENT SHIPMENTS
        |--------------------------------------------------------------------------
        */

        $recentShipments = $allShipments
            ->take(5);


        /*
        |--------------------------------------------------------------------------
        | TOTAL SHIPMENTS
        |--------------------------------------------------------------------------
        */

        $totalShipments = $allShipments->count();


        /*
        |--------------------------------------------------------------------------
        | IN TRANSIT
        |--------------------------------------------------------------------------
        */

        $inTransit = $allShipments->filter(function ($shipment) {

            return in_array(
                strtolower($shipment->status ?? ''),
                [
                    'in transit',
                    'transit',
                    'in_transit'
                ]
            );

        })->count();


        /*
        |--------------------------------------------------------------------------
        | ARRIVED
        |--------------------------------------------------------------------------
        */

        $arrived = $allShipments->filter(function ($shipment) {

            return strtolower($shipment->status ?? '') === 'arrived';

        })->count();


        /*
        |--------------------------------------------------------------------------
        | DELIVERED
        |--------------------------------------------------------------------------
        */

        $delivered = $allShipments->filter(function ($shipment) {

            return in_array(
                strtolower($shipment->status ?? ''),
                [
                    'delivered',
                    'complete',
                    'completed'
                ]
            );

        })->count();


        /*
        |--------------------------------------------------------------------------
        | PENDING
        |--------------------------------------------------------------------------
        */

        $pending = $allShipments->filter(function ($shipment) {

            return in_array(
                strtolower($shipment->status ?? ''),
                [
                    'pending',
                    'pending booking',
                    'pending_documents',
                    'pending documents'
                ]
            );

        })->count();


        /*
        |--------------------------------------------------------------------------
        | INVOICE DATA
        |--------------------------------------------------------------------------
        */

        $invoices = Invoice::where('company_id', $companyId)
            ->where('bill_to_id', $customerId)
            ->where('type', 'AR')
            ->whereNull('deleted_at')
            ->latest()
            ->get();


        $totalInvoices = $invoices->count();

        $totalInvoiceAmount = $invoices->sum('total_amount');

        $paidInvoiceAmount = $invoices->sum('paid_amount');

        $outstandingInvoiceAmount = $invoices->sum('balance_amount');

        $overdueInvoiceAmount = $invoices
            ->filter(function ($invoice) {
                return strtolower($invoice->status ?? '') !== 'paid'
                    && !empty($invoice->due_date)
                    && \Carbon\Carbon::parse($invoice->due_date)->lt(today())
                    && (float) ($invoice->balance_amount ?? 0) > 0;
            })
            ->sum('balance_amount');


        /*
        |--------------------------------------------------------------------------
        | UPCOMING SHIPMENTS
        |--------------------------------------------------------------------------
        */

        $upcomingShipments = $allShipments
            ->filter(function ($shipment) {

                return !empty($shipment->etd)
                    && $shipment->etd >= now();

            })
            ->sortBy('etd')
            ->take(5)
            ->values();


        /*
        |--------------------------------------------------------------------------
        | SHIPMENT STATUS COUNTS
        |--------------------------------------------------------------------------
        */

        $shipmentStatus = [
            'inTransit' => $inTransit,
            'arrived'   => $arrived,
            'delivered' => $delivered,
            'pending'   => $pending,
        ];


        return view('client.clientdashboard', compact(
            'loggedInUser',

            'airImports',
            'airExports',
            'oceanImports',
            'oceanExports',

            'allShipments',
            'recentShipments',
            'upcomingShipments',

            'totalShipments',
            'inTransit',
            'arrived',
            'delivered',
            'pending',

            'shipmentStatus',

            'invoices',
            'totalInvoices',
            'totalInvoiceAmount',
            'paidInvoiceAmount',
            'outstandingInvoiceAmount',
            'overdueInvoiceAmount'
        ));
    }
       
    


    public function shipments()
    {
        $loggedInUser = auth()->user();
        $companyId = $loggedInUser->company_id;
        $customerId = $loggedInUser->trade_partner_id;

        if (!$customerId) {
            $airImports = collect();
            $airExports = collect();
            $oceanImports = collect();
            $oceanExports = collect();
            $trackingStatusMap = ['byNumber' => [], 'byTrackable' => []];
            return view('client.shipments', compact('airImports', 'airExports', 'oceanImports', 'oceanExports', 'trackingStatusMap'));
        }

        // Filter closure: match Master OR House-level customer, shipper, or consignee
        $filterClosure = function ($q) use ($customerId) {
            $q->where('dm_customer_id', $customerId)
              ->orWhere('dm_shipper_id', $customerId)
              ->orWhere('dm_consignee_id', $customerId)
              ->orWhereHas('hbls', function ($hq) use ($customerId) {
                  $hq->where('customer_id', $customerId)
                     ->orWhere('shipper_id', $customerId)
                     ->orWhere('consignee_id', $customerId);
              });
        };

        // Air Import
        $airImports = AirImport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['depPort', 'dstPort', 'carrier', 'dmCustomer', 'dmShipper', 'dmConsignee', 'dmNotify', 'hbls'])
            ->latest()
            ->get();

        // Air Export
        $airExports = AirExport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['depPort', 'dstPort', 'carrier', 'dmCustomer', 'dmShipper', 'dmConsignee', 'dmNotify', 'hbls'])
            ->latest()
            ->get();

        // Ocean Import
        $oceanImports = OceanImport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['portOfLoading', 'portOfDischarge', 'placeOfDelivery', 'finalDestination', 'receipt', 'vessel', 'carrier', 'dmCustomer', 'dmShipper', 'dmConsignee', 'dmNotify', 'containers.containerType', 'containers.packageUnit', 'hbls'])
            ->latest()
            ->get();

        // Ocean Export
        $oceanExports = OceanExport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['portOfLoading', 'portOfDischarge', 'placeOfDelivery', 'finalDestination', 'placeOfReceipt', 'vessel', 'carrier', 'dmCustomer', 'dmShipper', 'dmConsignee', 'dmNotify', 'containers.containerType', 'containers.packageUnit', 'hbls'])
            ->latest()
            ->get();

        // Synchronized tracking status map from ShipmentTracking
        $trackings = \App\Models\ShipmentTracking::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->get(['tracking_number', 'trackable_type', 'trackable_id', 'current_status']);

        $byNumber = [];
        $byTrackable = [];
        foreach ($trackings as $tr) {
            $mapped = $this->mapTrackingStatusToClientLabel($tr->current_status);
            if ($tr->tracking_number) {
                $byNumber[strtoupper(trim($tr->tracking_number))] = $mapped;
            }
            if ($tr->trackable_type && $tr->trackable_id) {
                $byTrackable[$tr->trackable_type . '#' . $tr->trackable_id] = $mapped;
            }
        }
        $trackingStatusMap = ['byNumber' => $byNumber, 'byTrackable' => $byTrackable];

        return view('client.shipments', compact(
            'airImports',
            'airExports',
            'oceanImports',
            'oceanExports',
            'trackingStatusMap'
        ));
    }

    private function mapTrackingStatusToClientLabel(?string $raw): string
    {
        $st = strtoupper(trim((string) $raw));
        if (in_array($st, ['DELIVERED', 'EMPTY_RETURNED', 'GATE_OUT_FULL', 'COMPLETED'], true) || str_contains($st, 'DELIVER')) {
            return 'Delivered';
        }
        if (in_array($st, ['ARRIVED', 'DISCHARGED', 'CUSTOMS_CLEARED', 'AVAILABLE_FOR_PICKUP', 'POD_ARRIVED'], true) || str_contains($st, 'ARRIV') || str_contains($st, 'DISCHARG')) {
            return 'Arrived at Port';
        }
        if (in_array($st, ['IN_TRANSIT', 'DEPARTED', 'LOADED', 'ON_VESSEL', 'TRANSSHIPMENT'], true) || str_contains($st, 'TRANSIT') || str_contains($st, 'DEPART')) {
            return 'In Transit';
        }
        return 'Booking Placed';
    }

    public function tracking(Request $request)
    {
        $loggedInUser = auth()->user();
        $companyId = $loggedInUser->company_id;
        $customerId = $loggedInUser->trade_partner_id;

        $searchNumber = strtoupper(trim((string) $request->get('q', $request->get('number', ''))));
        $activeTracking = null;
        $errorMessage = null;

        if (!$customerId) {
            // Strictly isolate: If logged-in user has no linked customer profile, return empty collections
            $oceanImports = collect();
            $oceanExports = collect();
            $recentShipments = collect();
        } else {
            // Fetch real ocean import shipments for this specific customer (Master or HBL)
            $oceanImports = OceanImport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'containers'])
                ->where('company_id', $companyId)
                ->where(function ($sub) use ($customerId) {
                    $sub->where('dm_customer_id', $customerId)
                        ->orWhere('dm_shipper_id', $customerId)
                        ->orWhere('dm_consignee_id', $customerId)
                        ->orWhereHas('hbls', fn($hq) => $hq->where('customer_id', $customerId)->orWhere('shipper_id', $customerId)->orWhere('consignee_id', $customerId));
                })
                ->latest()
                ->take(15)
                ->get();

            // Fetch real ocean export shipments for this specific customer (Master or HBL)
            $oceanExports = OceanExport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'containers'])
                ->where('company_id', $companyId)
                ->where(function ($sub) use ($customerId) {
                    $sub->where('dm_customer_id', $customerId)
                        ->orWhere('dm_shipper_id', $customerId)
                        ->orWhere('dm_consignee_id', $customerId)
                        ->orWhereHas('hbls', fn($hq) => $hq->where('customer_id', $customerId)->orWhere('shipper_id', $customerId)->orWhere('consignee_id', $customerId));
                })
                ->latest()
                ->take(15)
                ->get();

            // Combine into unified recent shipments list
            $recentShipments = collect();
            foreach ($oceanImports as $oi) {
                $oi->shipment_direction = 'Import';
                $recentShipments->push($oi);
            }
            foreach ($oceanExports as $oe) {
                $oe->shipment_direction = 'Export';
                $recentShipments->push($oe);
            }
            $recentShipments = $recentShipments->sortByDesc('created_at')->values();
        }

        // Whitelist of container numbers & MBL numbers belonging to this customer
        $allowedNumbers = collect();
        foreach ($recentShipments as $shp) {
            if (!empty($shp->mbl_no)) {
                $allowedNumbers->push(strtoupper(trim($shp->mbl_no)));
            }
            if ($shp->containers) {
                foreach ($shp->containers as $c) {
                    if (!empty($c->container_no)) {
                        $allowedNumbers->push(strtoupper(trim($c->container_no)));
                    }
                }
            }
        }
        $allowedNumbers = $allowedNumbers->unique()->values();

        if ($searchNumber) {
            // Strict fail-closed authorization check: customerId must exist and number must belong to this customer
            if (!$customerId || !$allowedNumbers->contains($searchNumber)) {
                $errorMessage = "Container / B/L '{$searchNumber}' does not belong to your account shipments.";
                $activeTracking = null;
            } else {
                $matchedShipment = $recentShipments->first(function ($s) use ($searchNumber) {
                    if (strtoupper((string) $s->mbl_no) === $searchNumber) return true;
                    if (strtoupper((string) $s->file_no) === $searchNumber) return true;
                    if ($s->hbls && $s->hbls->contains(fn($h) => strtoupper((string) $h->hbl_no) === $searchNumber)) return true;
                    return $s->containers && $s->containers->contains(fn($c) => strtoupper((string) $c->container_no) === $searchNumber);
                });

                if (!$matchedShipment) {
                    $errorMessage = 'Tracking number not found in your shipments.';
                } else {
                    // ALWAYS query live carrier network on search via ShipmentBeat API
                    try {
                        $activeTracking = \App\Services\Tracking\TrackingManager::syncTracking(
                            trackingNumber: $searchNumber,
                            type: 'container',
                            shipment: $matchedShipment
                        );
                    } catch (\Throwable $e) {
                        // Fall back to database record if carrier network timed out or threw exception
                        $activeTracking = \App\Models\ShipmentTracking::withoutGlobalScopes()
                            ->with(['events'])
                            ->where('company_id', $companyId)
                            ->where('tracking_number', $searchNumber)
                            ->first();

                        if (!$activeTracking) {
                            $errorMessage = $e->getMessage();
                        }
                    }
                }
            }
        } elseif ($recentShipments->isNotEmpty()) {
            // Auto-load first container of this customer's most recent shipment with live carrier telemetry
            $firstContainer = $recentShipments->pluck('containers')->flatten()->first()?->container_no;
            if ($firstContainer) {
                $searchNumber = $firstContainer;
                $matchedShipment = $recentShipments->first(function ($s) use ($firstContainer) {
                    return $s->containers && $s->containers->contains(fn($c) => strtoupper((string) $c->container_no) === $firstContainer);
                });

                try {
                    $activeTracking = \App\Services\Tracking\TrackingManager::syncTracking(
                        trackingNumber: $firstContainer,
                        type: 'container',
                        shipment: $matchedShipment
                    );
                } catch (\Throwable $e) {
                    $activeTracking = \App\Models\ShipmentTracking::withoutGlobalScopes()
                        ->with(['events'])
                        ->where('company_id', $companyId)
                        ->where('tracking_number', $firstContainer)
                        ->first();
                }
            }
        }

        return view('client.tracking', compact('oceanImports', 'oceanExports', 'recentShipments', 'activeTracking', 'searchNumber', 'errorMessage'));
    }

    public function bookings()
    {
        $user = auth()->user();
        $companyId = $user->company_id;
        $customerId = $user->trade_partner_id;

        $ports = \App\Models\Port::orderBy('name')->get(['id', 'name', 'code', 'type']);

        if (!$companyId || !$customerId) {
            $oceanBookings = collect();
            $airBookings = collect();
            $quotes = collect();
            return view('client.booking', compact('ports', 'oceanBookings', 'airBookings', 'quotes'));
        }

        $oceanBookings = \App\Models\OceanBooking::with(['pol', 'pod'])
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->latest()
            ->take(15)
            ->get();

        $airBookings = \App\Models\AirBooking::with(['depPort', 'dstPort'])
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->latest()
            ->take(15)
            ->get();

        $quotes = \App\Models\Quotation::where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->where('status', '!=', 'Draft')
            ->latest()
            ->get(['id', 'quote_no', 'transport_mode', 'pol_id', 'pod_id', 'status']);

        return view('client.booking', compact('ports', 'oceanBookings', 'airBookings', 'quotes'));
    }

    public function storeBooking(Request $request)
    {
        $user = auth()->user();
        abort_if(!$user || !$user->company_id || !$user->trade_partner_id, 403, 'Your account is not linked to a customer profile.');

        $validated = $request->validate([
            'mode'         => 'required|in:OCEAN,AIR',
            'pol_id'       => 'required|integer|exists:ports,id',
            'pod_id'       => 'required|integer|exists:ports,id',
            'etd'          => 'nullable|date',
            'eta'          => array_filter(['nullable', 'date', $request->filled('etd') ? 'after_or_equal:etd' : null]),
            'ship_mode'    => 'nullable|string|max:30',
            'cargo_type'   => 'nullable|string|max:50',
            'pkg_qty'      => 'nullable|numeric|min:0',
            'weight_kg'    => 'nullable|numeric|min:0',
            'volume_cbm'   => 'nullable|numeric|min:0',
            'quotation_no' => 'nullable|string|max:100',
            'description'  => 'nullable|string|max:1000',
        ]);

        // Verify quotation_no belongs to this tenant + customer if provided
        $quotationNo = null;
        if (!empty($validated['quotation_no'])) {
            $ownQuote = \App\Models\Quotation::where('company_id', $user->company_id)
                ->where('customer_id', $user->trade_partner_id)
                ->where('quote_no', $validated['quotation_no'])
                ->first();
            if ($ownQuote) {
                $quotationNo = $ownQuote->quote_no;
            }
        }

        if ($validated['mode'] === 'OCEAN') {
            $bookingNo = 'OBK-' . date('ymdHis') . '-' . random_int(10, 99);
            \App\Models\OceanBooking::create([
                'company_id'        => $user->company_id,
                'customer_id'       => $user->trade_partner_id,
                'actual_shipper_id' => $user->trade_partner_id,
                'booking_no'        => $bookingNo,
                'booking_date'      => now()->toDateString(),
                'quotation_no'      => $quotationNo,
                'pol_id'            => $validated['pol_id'],
                'pod_id'            => $validated['pod_id'],
                'etd'               => $validated['etd'] ?? null,
                'eta'               => $validated['eta'] ?? null,
                'ship_mode'         => $validated['ship_mode'] ?? 'FCL',
                'cargo_type'        => $validated['cargo_type'] ?? 'GENERAL CARGO',
                'pkg_qty'           => $validated['pkg_qty'] ?? 0,
                'weight_kg'         => $validated['weight_kg'] ?? 0,
                'measure_cbm'       => $validated['volume_cbm'] ?? 0,
                'description'       => $validated['description'] ?? null,
                'remarks'           => 'Submitted via Client Portal by ' . $user->name,
                'status'            => 'OPEN',
            ]);
        } else {
            $bookingNo = 'ABK-' . date('ymdHis') . '-' . random_int(10, 99);
            \App\Models\AirBooking::create([
                'company_id'    => $user->company_id,
                'customer_id'   => $user->trade_partner_id,
                'shipper_id'    => $user->trade_partner_id,
                'booking_no'    => $bookingNo,
                'booking_date'  => now()->toDateString(),
                'dep_port_id'   => $validated['pol_id'],
                'dst_port_id'   => $validated['pod_id'],
                'etd'           => $validated['etd'] ?? null,
                'eta'           => $validated['eta'] ?? null,
                'ship_type'     => $validated['ship_mode'] ?? 'NORMAL',
                'cargo_type'    => $validated['cargo_type'] ?? 'GENERAL CARGO',
                'pkg_qty'       => $validated['pkg_qty'] ?? 0,
                'gross_weight'  => $validated['weight_kg'] ?? 0,
                'volume'        => $validated['volume_cbm'] ?? 0,
                'handling_info' => trim(($quotationNo ? "Quote: {$quotationNo}. " : '') . ($validated['description'] ?? '') . ' [Client Portal Request]'),
                'status'        => 'OPEN',
            ]);
        }

        return redirect()->route('client.bookings')
            ->with('success', "Booking request {$bookingNo} submitted successfully.");
    }

    public function documents()
    {
        return view('client.document');
    }

    public function requests()
    {
        $user = auth()->user();
        $companyId = $user->company_id;
        $customerId = $user->trade_partner_id;

        $ports = \App\Models\Port::orderBy('name')->get(['id', 'name', 'code', 'type']);

        if (!$companyId || !$customerId) {
            $recentRequests = collect();
            return view('client.request', compact('ports', 'recentRequests'));
        }

        $recentRequests = \App\Models\Quotation::with(['pol', 'pod'])
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->where('status', '!=', 'Draft')
            ->latest()
            ->take(15)
            ->get();

        return view('client.request', compact('ports', 'recentRequests'));
    }

    public function storeRequest(Request $request)
    {
        $user = auth()->user();
        abort_if(!$user || !$user->company_id || !$user->trade_partner_id, 403, 'Your account is not linked to a customer profile.');

        $validated = $request->validate([
            'transport_mode' => 'required|in:Ocean,Air',
            'shipping_type'  => 'required|in:Import,Export',
            'pol_id'         => 'required|integer|exists:ports,id',
            'pod_id'         => 'required|integer|exists:ports,id',
            'commodity'      => 'required|string|max:255',
            'pkg_qty'        => 'nullable|numeric|min:0',
            'weight_kg'      => 'nullable|numeric|min:0',
            'volume_cbm'     => 'nullable|numeric|min:0',
            'remark'         => 'nullable|string|max:1000',
        ]);

        $quoteNo = 'RFQ-' . date('ymdHis') . '-' . random_int(10, 99);

        \App\Models\Quotation::create([
            'company_id'     => $user->company_id,
            'customer_id'    => $user->trade_partner_id,
            'created_by_id'  => $user->id,
            'quote_no'       => $quoteNo,
            'quote_date'     => now()->toDateString(),
            'create_date'    => now()->toDateString(),
            'transport_mode' => $validated['transport_mode'],
            'shipping_type'  => $validated['shipping_type'],
            'pol_id'         => $validated['pol_id'],
            'pod_id'         => $validated['pod_id'],
            'commodity'      => $validated['commodity'],
            'pkg_qty'        => $validated['pkg_qty'] ?? 0,
            'weight_kg'      => $validated['weight_kg'] ?? 0,
            'volume_cbm'     => $validated['volume_cbm'] ?? 0,
            'remark'         => $validated['remark'] ?? null,
            'status'         => 'Pending',
        ]);

        return redirect()->route('client.requests')
            ->with('success', "Quotation request {$quoteNo} submitted successfully.");
    }

    public function messages()
    {
        return view('client.message');
    }

    public function notifications()
    {
        $loggedInUser = auth()->user();
        $companyId = $loggedInUser->company_id;
        $customerId = $loggedInUser->trade_partner_id;

        if (!$customerId) {
            $sortedNotifications = collect();
            $totalNotifications = 0;
            $shipmentCount = 0;
            $milestoneCount = 0;
            $invoiceCount = 0;
            $quoteCount = 0;
            return view('client.notification', compact(
                'sortedNotifications',
                'totalNotifications',
                'shipmentCount',
                'milestoneCount',
                'invoiceCount',
                'quoteCount'
            ));
        }

        $filterClosure = function ($q) use ($customerId) {
            $q->where('dm_customer_id', $customerId)
              ->orWhere('dm_shipper_id', $customerId)
              ->orWhere('dm_consignee_id', $customerId);
        };

        $notifications = collect();

        // 1. Fetch Ocean Imports
        $oceanImports = OceanImport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['portOfLoading', 'portOfDischarge', 'vessel', 'carrier', 'hbls'])
            ->latest()
            ->take(30)
            ->get();

        foreach ($oceanImports as $oi) {
            $pol = $oi->portOfLoading->name ?? ($oi->portOfLoading->code ?? 'Origin Port');
            $pod = $oi->portOfDischarge->name ?? ($oi->portOfDischarge->code ?? 'Discharge Port');
            $vessel = $oi->vessel->name ?? ($oi->carrier->name ?? 'Ocean Carrier');
            $fileNo = $oi->file_no ?? 'MOI-'.$oi->id;
            $mbl = $oi->mbl_no ?? '-';

            // Event A: Shipment Booking Created
            $notifications->push([
                'id' => 'oi-created-'.$oi->id,
                'category' => 'shipment',
                'type' => 'Ocean Import',
                'icon' => 'bi-water',
                'icon_color' => '#1d4ed8',
                'icon_bg' => '#eff6ff',
                'priority' => 'info',
                'title' => 'Ocean Import Booking Placed: ' . $fileNo,
                'message' => "Shipment scheduled for maritime corridor {$pol} &rarr; {$pod}. Carrier: {$vessel}. Master Ref: {$mbl}.",
                'ref_no' => $fileNo,
                'link' => route('client.shipments'),
                'link_text' => 'View Shipment',
                'time' => $oi->created_at ?? now(),
                'status' => 'Booking Confirmed',
                'badge' => 'Shipment Created'
            ]);

            // Event B: Departure (ATD or In Transit status)
            if ($oi->atd || stripos($oi->status, 'transit') !== false || stripos($oi->status, 'departed') !== false) {
                $notifications->push([
                    'id' => 'oi-departed-'.$oi->id,
                    'category' => 'milestone',
                    'type' => 'Maritime Transit',
                    'icon' => 'bi-arrow-repeat',
                    'icon_color' => '#0284c7',
                    'icon_bg' => '#f0f9ff',
                    'priority' => 'milestone',
                    'title' => 'Vessel In Transit: ' . $fileNo,
                    'message' => "Vessel {$vessel} is en route to destination port {$pod}. Estimated Arrival: " . ($oi->eta ? \Carbon\Carbon::parse($oi->eta)->format('d M Y') : 'TBA') . ".",
                    'ref_no' => $fileNo,
                    'link' => route('client.tracking') . '?number=' . urlencode($oi->mbl_no ?: $fileNo),
                    'link_text' => 'Track Live Vessel',
                    'time' => $oi->atd ? \Carbon\Carbon::parse($oi->atd) : ($oi->created_at ? $oi->created_at->addHours(4) : now()),
                    'status' => 'In Transit',
                    'badge' => 'Transit Update'
                ]);
            }

            // Event C: Arrival / Port Berth
            if (stripos($oi->status, 'arrived') !== false || stripos($oi->status, 'port') !== false) {
                $notifications->push([
                    'id' => 'oi-arrived-'.$oi->id,
                    'category' => 'milestone',
                    'type' => 'Port Arrival',
                    'icon' => 'bi-geo-alt',
                    'icon_color' => '#059669',
                    'icon_bg' => '#ecfdf5',
                    'priority' => 'action',
                    'title' => 'Cargo Arrived at Destination Port: ' . $fileNo,
                    'message' => "Consignment has safely berthed at {$pod}. Discharge and terminal verification in progress.",
                    'ref_no' => $fileNo,
                    'link' => route('client.shipments'),
                    'link_text' => 'Check Customs',
                    'time' => $oi->ata ? \Carbon\Carbon::parse($oi->ata) : now(),
                    'status' => 'Arrived at Port',
                    'badge' => 'Discharge Complete'
                ]);
            }

            // Event D: Delivery / Final Release
            if (stripos($oi->status, 'delivered') !== false || stripos($oi->status, 'complete') !== false) {
                $notifications->push([
                    'id' => 'oi-delivered-'.$oi->id,
                    'category' => 'milestone',
                    'type' => 'Final Delivery',
                    'icon' => 'bi-check2-circle',
                    'icon_color' => '#059669',
                    'icon_bg' => '#ecfdf5',
                    'priority' => 'success',
                    'title' => 'Shipment Delivered Successfully: ' . $fileNo,
                    'message' => "Shipment {$fileNo} has cleared customs and container cargo was successfully delivered to consignee.",
                    'ref_no' => $fileNo,
                    'link' => route('client.shipments'),
                    'link_text' => 'POD Archive',
                    'time' => $oi->updated_at ?? now(),
                    'status' => 'Delivered',
                    'badge' => 'Delivered'
                ]);
            }
        }

        // 2. Fetch Ocean Exports
        $oceanExports = OceanExport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['portOfLoading', 'portOfDischarge', 'vessel', 'carrier', 'hbls'])
            ->latest()
            ->take(30)
            ->get();

        foreach ($oceanExports as $oe) {
            $pol = $oe->portOfLoading->name ?? ($oe->portOfLoading->code ?? 'POL');
            $pod = $oe->portOfDischarge->name ?? ($oe->portOfDischarge->code ?? 'POD');
            $fileNo = $oe->file_no ?? 'MOE-'.$oe->id;

            $notifications->push([
                'id' => 'oe-created-'.$oe->id,
                'category' => 'shipment',
                'type' => 'Ocean Export',
                'icon' => 'bi-ship',
                'icon_color' => '#0d9488',
                'icon_bg' => '#f0fdfa',
                'priority' => 'info',
                'title' => 'Ocean Export Booking Confirmed: ' . $fileNo,
                'message' => "Outbound maritime freight scheduled from {$pol} to {$pod}. Carrier booking confirmed.",
                'ref_no' => $fileNo,
                'link' => route('client.shipments'),
                'link_text' => 'View Shipment',
                'time' => $oe->created_at ?? now(),
                'status' => $oe->status ?? 'Booking Placed',
                'badge' => 'Export Booking'
            ]);
        }

        // 3. Fetch Air Freight
        $airImports = AirImport::where('company_id', $companyId)
            ->where($filterClosure)
            ->with(['depPort', 'dstPort', 'carrier'])
            ->latest()
            ->take(20)
            ->get();

        foreach ($airImports as $ai) {
            $dep = $ai->depPort->name ?? ($ai->depPort->code ?? 'Origin Airport');
            $dst = $ai->dstPort->name ?? ($ai->dstPort->code ?? 'Dest Airport');
            $fileNo = $ai->file_no ?? 'MAI-'.$ai->id;

            $notifications->push([
                'id' => 'ai-created-'.$ai->id,
                'category' => 'shipment',
                'type' => 'Air Freight',
                'icon' => 'bi-airplane',
                'icon_color' => '#6366f1',
                'icon_bg' => '#eef2ff',
                'priority' => 'info',
                'title' => 'Air Freight Shipment Issued: ' . $fileNo,
                'message' => "Air cargo movement logged from {$dep} to {$dst}. Flight: " . ($ai->flight_no ?: 'Scheduled') . ". MAWB: " . ($ai->mawb_no ?: '-') . ".",
                'ref_no' => $fileNo,
                'link' => route('client.shipments'),
                'link_text' => 'View Flight Schedule',
                'time' => $ai->created_at ?? now(),
                'status' => $ai->status ?? 'In Transit',
                'badge' => 'Air Freight'
            ]);
        }

        // 4. Fetch Invoices for this customer
        $invoices = \Illuminate\Support\Facades\DB::table('invoices as i')
            ->leftJoin('currencies as c', 'c.id', '=', 'i.currency_id')
            ->where('i.company_id', $companyId)
            ->where('i.bill_to_id', $customerId)
            ->where('i.type', 'AR')
            ->whereIn('i.status', ['POSTED', 'PARTIAL', 'PAID'])
            ->whereNull('i.deleted_at')
            ->latest('i.invoice_date')
            ->take(20)
            ->get(['i.id', 'i.invoice_no', 'i.invoice_date', 'i.due_date', 'i.total_amount', 'i.paid_amount', 'i.balance_amount', 'i.status', 'c.code as currency_code']);

        foreach ($invoices as $inv) {
            $curr = $inv->currency_code ?: 'USD';
            $amt = number_format((float) $inv->total_amount, 2);

            $notifications->push([
                'id' => 'inv-posted-'.$inv->id,
                'category' => 'invoice',
                'type' => 'Commercial Billing',
                'icon' => 'bi-receipt-cutoff',
                'icon_color' => '#d97706',
                'icon_bg' => '#fffbeb',
                'priority' => ($inv->status === 'PAID') ? 'success' : 'action',
                'title' => 'AR Commercial Invoice Issued: ' . $inv->invoice_no,
                'message' => "Official invoice #{$inv->invoice_no} has been posted for {$curr} {$amt}. Status: {$inv->status}. Due Date: " . ($inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d M Y') : 'Net 30') . ".",
                'ref_no' => $inv->invoice_no,
                'link' => route('cp.invoices.show', $inv->id),
                'link_text' => 'Review Invoice',
                'time' => $inv->invoice_date ? \Carbon\Carbon::parse($inv->invoice_date) : now(),
                'status' => $inv->status,
                'badge' => 'Invoice ' . $inv->status
            ]);
        }

        // 5. Fetch Quotations for this customer
        $quotes = \Illuminate\Support\Facades\DB::table('quotations as q')
            ->leftJoin('ports as pol', 'pol.id', '=', 'q.pol_id')
            ->leftJoin('ports as pod', 'pod.id', '=', 'q.pod_id')
            ->where('q.company_id', $companyId)
            ->where('q.customer_id', $customerId)
            ->where('q.status', '!=', 'Draft')
            ->whereNull('q.deleted_at')
            ->latest('q.quote_date')
            ->take(20)
            ->get(['q.id', 'q.quote_no', 'q.quote_date', 'q.expiry_date', 'q.transport_mode', 'q.commodity', 'q.status', 'pol.name as pol_name', 'pod.name as pod_name']);

        foreach ($quotes as $q) {
            $notifications->push([
                'id' => 'quote-sent-'.$q->id,
                'category' => 'quote',
                'type' => 'Freight Quotation',
                'icon' => 'bi-file-earmark-check',
                'icon_color' => '#4f46e5',
                'icon_bg' => '#eef2ff',
                'priority' => 'info',
                'title' => 'Freight Quotation Active: ' . $q->quote_no,
                'message' => "Quotation #{$q->quote_no} ready for review on route " . ($q->pol_name ?: 'POL') . " &rarr; " . ($q->pod_name ?: 'POD') . ". Valid until " . ($q->expiry_date ? \Carbon\Carbon::parse($q->expiry_date)->format('d M Y') : 'Open') . ".",
                'ref_no' => $q->quote_no,
                'link' => route('cp.quotes.show', $q->id),
                'link_text' => 'Review Quotation',
                'time' => $q->quote_date ? \Carbon\Carbon::parse($q->quote_date) : now(),
                'status' => $q->status,
                'badge' => 'Quotation ' . $q->status
            ]);
        }

        // Chronological Sort: newest events first
        $sortedNotifications = $notifications->sortByDesc(function ($item) {
            return $item['time'] instanceof \Carbon\Carbon ? $item['time']->timestamp : strtotime($item['time']);
        })->values();

        $totalNotifications = $sortedNotifications->count();
        $shipmentCount = $sortedNotifications->where('category', 'shipment')->count();
        $milestoneCount = $sortedNotifications->where('category', 'milestone')->count();
        $invoiceCount = $sortedNotifications->where('category', 'invoice')->count();
        $quoteCount = $sortedNotifications->where('category', 'quote')->count();

        return view('client.notification', compact(
            'sortedNotifications',
            'totalNotifications',
            'shipmentCount',
            'milestoneCount',
            'invoiceCount',
            'quoteCount'
        ));
    }

    public function reports()
    {
        return view('client.report');
    }

    public function company()
    {
        return view('client.company');
    }

    public function settings()
    {
        return view('client.setting');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreClientRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Client $client)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Client $client)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateClientRequest $request, Client $client)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Client $client)
    {
        //
    }

    public function search(Request $request)
{
    $q = trim((string) $request->query('q', ''));
 
    if (mb_strlen($q) < 2) {
        return response()->json(['results' => []]);
    }
 
    // % aur _ ko escape kar do taake user wildcard na laga sake
    $like = '%' . addcslashes($q, '%_\\') . '%';
 
    $user = auth()->user();
    $companyId = $user?->company_id;
    $customerId = $user?->trade_partner_id;

    if (!$customerId || !$companyId) {
        return response()->json(['results' => []]);
    }
 
    // id = shipments page ki section id, refs = file_no ke ilawa jin columns mein bhi search ho
    $tabs = [
        ['id' => 'air-import',   'label' => 'Air Import',   'mode' => 'air',   'model' => \App\Models\AirImport::class,   'refs' => ['mawb_no']],
        ['id' => 'air-export',   'label' => 'Air Export',   'mode' => 'air',   'model' => \App\Models\AirExport::class,   'refs' => ['mawb_no']],
        ['id' => 'ocean-import', 'label' => 'Ocean Import', 'mode' => 'ocean', 'model' => \App\Models\OceanImport::class, 'refs' => ['mbl_no']],
        ['id' => 'ocean-export', 'label' => 'Ocean Export', 'mode' => 'ocean', 'model' => \App\Models\OceanExport::class, 'refs' => ['mbl_no', 'booking_no']],
    ];
 
    $found = [];   // file_no => ['file_no' => ..., 'tabs' => [...]]
 
    foreach ($tabs as $tab) {
        $rows = $tab['model']::query()
            ->where('company_id', $companyId)
            ->where(function ($sub) use ($customerId) {
                $sub->where('dm_customer_id', $customerId)
                    ->orWhere('dm_shipper_id', $customerId)
                    ->orWhere('dm_consignee_id', $customerId);
            })
            ->where(function ($w) use ($like, $tab) {
                $w->where('file_no', 'like', $like);
                foreach ($tab['refs'] as $col) {
                    $w->orWhere($col, 'like', $like);
                }
            })
            ->orderByDesc('id')
            ->limit(8)
            ->get(['file_no']);
 
        foreach ($rows as $row) {
            $key = $row->file_no;
            if (empty($key)) continue;
 
            $found[$key]['file_no'] = $key;
            $found[$key]['tabs'][]  = [
                'id'    => $tab['id'],
                'label' => $tab['label'],
                'mode'  => $tab['mode'],
            ];
        }
    }
 
    return response()->json([
        'results' => array_slice(array_values($found), 0, 8),
    ]);
}
 
}