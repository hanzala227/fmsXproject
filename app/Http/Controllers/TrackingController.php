<?php

namespace App\Http\Controllers;

use App\Models\OceanImport;
use App\Models\ShipmentTracking;
use App\Models\TrackingEvent;
use App\Services\Tracking\TrackingManager;
use Illuminate\Http\Request;
use Throwable;

class TrackingController extends Controller
{
    /**
     * Allowed shipment models to prevent arbitrary class instantiation.
     */
    protected const ALLOWED_SHIPMENT_MODELS = [
        'ocean_import' => \App\Models\OceanImport::class,
        'ocean_export' => \App\Models\OceanExport::class,
        'air_import' => \App\Models\AirImport::class,
        'air_export' => \App\Models\AirExport::class,
        'truck' => \App\Models\TruckShipment::class,
        \App\Models\OceanImport::class => \App\Models\OceanImport::class,
        \App\Models\OceanExport::class => \App\Models\OceanExport::class,
        \App\Models\AirImport::class => \App\Models\AirImport::class,
        \App\Models\AirExport::class => \App\Models\AirExport::class,
        \App\Models\TruckShipment::class => \App\Models\TruckShipment::class,
    ];

    /**
     * Admin Tracking Center view.
     */
    public function adminIndex(Request $request)
    {
        // If a customer/client user accesses the internal tracking center,
        // redirect them to their dedicated client portal tracking view
        if (auth()->check() && (auth()->user()->isClient() || auth()->user()->role === 'client')) {
            return redirect()->route('client.tracking');
        }

        $query = ShipmentTracking::with(['events', 'trackable.dmCustomer', 'trackable.dmShipper', 'trackable.dmConsignee'])
            ->latest('last_polled_at');

        if (auth()->check() && !auth()->user()->isSuperAdmin() && auth()->user()->company_id) {
            $query->where('company_id', auth()->user()->company_id);
        }

        // Scope to specific customer if user has a trade_partner_id
        if (auth()->check() && auth()->user()->trade_partner_id) {
            $tpId = auth()->user()->trade_partner_id;
            $query->where(function ($q) use ($tpId) {
                $q->whereHasMorph('trackable', [\App\Models\OceanImport::class, \App\Models\OceanExport::class], function ($sq) use ($tpId) {
                    $sq->where('dm_customer_id', $tpId)
                       ->orWhere('dm_shipper_id', $tpId)
                       ->orWhere('dm_consignee_id', $tpId);
                });
            });
        }

        // Customer filter from dropdown (for Admin / Staff)
        if ($customerFilter = $request->get('customer_id')) {
            $query->where(function ($q) use ($customerFilter) {
                $q->whereHasMorph('trackable', [\App\Models\OceanImport::class, \App\Models\OceanExport::class], function ($sq) use ($customerFilter) {
                    $sq->where('dm_customer_id', $customerFilter)
                       ->orWhere('dm_shipper_id', $customerFilter)
                       ->orWhere('dm_consignee_id', $customerFilter);
                });
            });
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('tracking_number', 'like', "%{$search}%")
                  ->orWhere('vessel_name', 'like', "%{$search}%")
                  ->orWhere('origin_name', 'like', "%{$search}%")
                  ->orWhere('destination_name', 'like', "%{$search}%");
            });
        }

        if ($carrier = $request->get('carrier')) {
            $query->where('carrier_code', $carrier);
        }

        if ($status = $request->get('status')) {
            $query->where('current_status', $status);
        }

        $trackings = $query->paginate(20)->withQueryString();

        $fleetMapItems = $trackings->getCollection()
            ->filter(fn($t) => !empty($t->map_data) && !empty($t->map_data['has_route']))
            ->map(function ($t) {
                return [
                    'id' => $t->id,
                    'tracking_number' => $t->tracking_number,
                    'carrier_code' => $t->carrier_code,
                    'status' => $t->current_status,
                    'map_data' => $t->map_data,
                ];
            })
            ->values();

        $carriers = ShipmentTracking::query()
            ->whereNotNull('carrier_code')
            ->distinct()
            ->pluck('carrier_code')
            ->filter()
            ->sort()
            ->values();

        $companyId = auth()->user()?->company_id;
        $customers = \App\Models\TradePartner::where('company_id', $companyId)
            ->where('type', 'CLIENT')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('tracking.index', compact('trackings', 'fleetMapItems', 'carriers', 'customers'));
    }

    /**
     * Live AJAX Tracking Sync from Carrier.
     */
    public function sync(Request $request)
    {
        $request->validate([
            'tracking_number' => 'required|string|min:3',
            'type' => 'nullable|string|in:container,mbl,booking,bol',
            'carrier_code' => 'nullable|string',
            'shipment_id' => 'nullable|integer',
            'shipment_type' => 'nullable|string',
        ]);

        try {
            $currentUser = auth()->user();
            $number = strtoupper(trim($request->tracking_number));
            $type = $request->type ?: 'container';
            $carrierCode = $request->carrier_code;

            // Strict customer isolation: clients/customers can only sync their own shipments/containers
            if ($currentUser && ($currentUser->role === 'client' || $currentUser->isCustomer())) {
                $companyId = $currentUser->company_id;
                $customerId = $currentUser->trade_partner_id;
                $ownsTracking = false;

                if ($companyId && $customerId) {
                    $ownsOceanImport = \App\Models\OceanImport::where('company_id', $companyId)
                        ->where(fn($q) => $q->where('dm_customer_id', $customerId)->orWhereHas('hbls', fn($h) => $h->where('customer_id', $customerId)))
                        ->where(fn($q) => $q->whereRaw('UPPER(mbl_no) = ?', [$number])
                            ->orWhereRaw('UPPER(file_no) = ?', [$number])
                            ->orWhereHas('containers', fn($c) => $c->whereRaw('UPPER(container_no) = ?', [$number])))
                        ->exists();

                    $ownsOceanExport = !$ownsOceanImport && \App\Models\OceanExport::where('company_id', $companyId)
                        ->where(fn($q) => $q->where('dm_customer_id', $customerId)->orWhereHas('hbls', fn($h) => $h->where('customer_id', $customerId)))
                        ->where(fn($q) => $q->whereRaw('UPPER(mbl_no) = ?', [$number])
                            ->orWhereRaw('UPPER(file_no) = ?', [$number])
                            ->orWhereHas('containers', fn($c) => $c->whereRaw('UPPER(container_no) = ?', [$number])))
                        ->exists();

                    $ownsTracking = $ownsOceanImport || $ownsOceanExport;
                }

                if (!$ownsTracking) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized: Tracking number does not belong to your shipments.',
                    ], 403);
                }
            }

            $shipment = null;
            $options = [];

            if ($request->shipment_id) {
                $requestedType = $request->shipment_type ?: \App\Models\OceanImport::class;
                $modelClass = self::ALLOWED_SHIPMENT_MODELS[$requestedType] ?? null;

                if (!$modelClass) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid shipment type specified.',
                    ], 422);
                }

                $shipment = $modelClass::withoutGlobalScopes()->find($request->shipment_id);

                if (!$shipment) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Shipment not found.',
                    ], 404);
                }

                // IDOR check: Verify the shipment belongs to the authenticated user's company
                if ($currentUser && !$currentUser->isSuperAdmin() && $currentUser->company_id) {
                    if ($shipment->company_id !== $currentUser->company_id) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Unauthorized: Shipment belongs to another company.',
                        ], 403);
                    }
                }
            } else {
                $companyId = $this->getCompanyId(false);
                $isSuperAdmin = $currentUser?->isSuperAdmin() ?? false;

                // Auto-resolve shipment from existing tracking record or container records within current tenant
                $trackingQuery = ShipmentTracking::where('tracking_number', $number);
                if ($companyId) {
                    $trackingQuery->where('company_id', $companyId);
                } elseif (!$isSuperAdmin) {
                    $trackingQuery->whereRaw('1 = 0');
                }
                $existingTracking = $trackingQuery->first();

                if ($existingTracking && $existingTracking->trackable) {
                    $shipment = $existingTracking->trackable;
                    if (empty($carrierCode) && !empty($existingTracking->carrier_code)) {
                        $carrierCode = $existingTracking->carrier_code;
                    }
                } else {
                    $importQuery = \App\Models\OceanImportContainer::where('container_no', $number);
                    if ($companyId) {
                        $importQuery->whereHas('oceanImport', fn($sq) => $sq->where('company_id', $companyId));
                    } elseif (!$isSuperAdmin) {
                        $importQuery->whereRaw('1 = 0');
                    }
                    $importContainer = $importQuery->first();

                    if ($importContainer && $importContainer->oceanImport) {
                        $shipment = $importContainer->oceanImport;
                    } else {
                        $exportQuery = \App\Models\OceanExportContainer::where('container_no', $number);
                        if ($companyId) {
                            $exportQuery->whereHas('oceanExport', fn($sq) => $sq->where('company_id', $companyId));
                        } elseif (!$isSuperAdmin) {
                            $exportQuery->whereRaw('1 = 0');
                        }
                        $exportContainer = $exportQuery->first();
                        if ($exportContainer && $exportContainer->oceanExport) {
                            $shipment = $exportContainer->oceanExport;
                        }
                    }
                }
            }

            if ($shipment && empty($carrierCode) && !empty($shipment->carrier_id)) {
                $carrierCode = $shipment->carrier->code ?? null;
            }

            // Client Portal IDOR & Quota Guard: Ensure client users can only track their own shipments/containers
            if ($currentUser && ($currentUser->isClient() || $currentUser->role === 'client')) {
                if (!$this->authorizeClientAccess($currentUser, $number, $shipment)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized: This container does not belong to your account.',
                    ], 403);
                }
            }

            $tracking = TrackingManager::syncTracking(
                trackingNumber: $number,
                type: $type,
                options: $options,
                shipment: $shipment,
                carrierCode: $carrierCode
            );

            return response()->json([
                'success' => true,
                'message' => 'Tracking synchronized successfully with carrier.',
                'tracking' => $tracking,
                'status_badge' => $tracking->status_badge,
                'events' => $tracking->events,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to synchronize tracking: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get live tracking details and event history via AJAX (API-first, DB fallback on error).
     */
    public function getDetails(Request $request)
    {
        $currentUser = auth()->user();
        $number = strtoupper(trim((string) $request->get('tracking_number')));
        $shipmentId = $request->get('shipment_id');
        $carrierCode = $request->get('carrier_code');
        $shipment = null;

        if ($shipmentId) {
            $requestedType = $request->get('shipment_type') ?: \App\Models\OceanImport::class;
            $modelClass = self::ALLOWED_SHIPMENT_MODELS[$requestedType] ?? null;

            if (!$modelClass) {
                return response()->json(['success' => false, 'message' => 'Invalid shipment type specified.'], 422);
            }

            $shipment = $modelClass::withoutGlobalScopes()->find($shipmentId);
            if ($shipment && $currentUser && !$currentUser->isSuperAdmin() && $currentUser->company_id) {
                if ($shipment->company_id !== $currentUser->company_id) {
                    return response()->json(['success' => false, 'message' => 'Unauthorized: Shipment belongs to another company.'], 403);
                }
            }

            if (!$number && $shipment) {
                $number = strtoupper(trim((string) ($shipment->containers?->first()?->container_no ?? ($shipment->mbl_no ?? ''))));
            }
        }

        if (!$number && !$shipmentId) {
            return response()->json(['success' => false, 'message' => 'Tracking number or shipment ID required.'], 400);
        }

        // Client Portal IDOR & Quota Guard: Ensure client users can only view their own shipments/containers
        if ($currentUser && ($currentUser->isClient() || $currentUser->role === 'client')) {
            if (!$this->authorizeClientAccess($currentUser, $number, $shipment)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: This container does not belong to your account.',
                ], 403);
            }
        }

        $apiError = null;
        if ($number && !$request->boolean('cached_only')) {
            try {
                $liveTracking = TrackingManager::syncTracking(
                    trackingNumber: $number,
                    type: $request->get('type', 'container'),
                    shipment: $shipment,
                    carrierCode: $carrierCode ?: ($shipment?->carrier?->code ?? null)
                );

                return response()->json([
                    'success' => true,
                    'source' => 'live_api',
                    'tracking' => $liveTracking,
                    'status_badge' => $liveTracking->status_badge,
                    'events' => $liveTracking->events,
                ]);
            } catch (Throwable $e) {
                $apiError = $e->getMessage();
            }
        }

        // Fallback to DB only if live API failed or cached_only was explicitly requested
        $query = ShipmentTracking::with(['events']);

        if ($currentUser && !$currentUser->isSuperAdmin() && $currentUser->company_id) {
            $query->where('company_id', $currentUser->company_id);
        }

        if ($number) {
            $query->where('tracking_number', $number);
        } elseif ($shipmentId) {
            $modelClass = self::ALLOWED_SHIPMENT_MODELS[$request->get('shipment_type') ?: \App\Models\OceanImport::class];
            $query->where('trackable_type', $modelClass)
                  ->where('trackable_id', $shipmentId);
        }

        $tracking = $query->latest('last_polled_at')->first();

        if (!$tracking) {
            return response()->json([
                'success' => false,
                'message' => $apiError ?: 'Tracking record not found.',
            ], $apiError ? 422 : 404);
        }

        return response()->json([
            'success' => true,
            'source' => 'db_fallback',
            'api_warning' => $apiError,
            'tracking' => $tracking,
            'status_badge' => $tracking->status_badge,
            'events' => $tracking->events,
        ]);
    }

    /**
     * Add manual milestone / operator note.
     */
    public function addManualEvent(Request $request)
    {
        $request->validate([
            'shipment_tracking_id' => 'nullable|required_without:tracking_number|exists:shipment_trackings,id',
            'tracking_number'      => 'nullable|required_without:shipment_tracking_id|string|max:100',
            'carrier_code'         => 'nullable|string|max:30',
            'title'                => 'required|string|max:255',
            'description'          => 'nullable|string',
            'event_date_time'      => 'required|date',
            'location_name'        => 'nullable|string|max:255',
            'event_classifier'     => 'required|in:ACT,EST,PLN',
        ]);

        $currentUser = auth()->user();
        $tracking = null;

        if ($request->filled('shipment_tracking_id')) {
            $tracking = ShipmentTracking::withoutGlobalScopes()->find($request->shipment_tracking_id);
        } elseif ($request->filled('tracking_number')) {
            $num = strtoupper(trim($request->tracking_number));
            $companyId = $currentUser?->company_id;
            $q = ShipmentTracking::withoutGlobalScopes()->where('tracking_number', $num);
            if ($companyId) {
                $q->where('company_id', $companyId);
            }
            $tracking = $q->first();

            if (!$tracking) {
                $tracking = ShipmentTracking::create([
                    'company_id'      => $companyId,
                    'tracking_number' => $num,
                    'carrier_code'    => $request->carrier_code ?: null,
                    'current_status'  => 'BOOKED',
                    'last_synced_at'  => now(),
                ]);
            }
        }

        if (!$tracking) {
            return response()->json([
                'success' => false,
                'message' => 'Tracking record not found.',
            ], 404);
        }

        if ($currentUser && !$currentUser->isSuperAdmin() && $currentUser->company_id) {
            if ($tracking->company_id !== $currentUser->company_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Tracking record belongs to another company.',
                ], 403);
            }
        }

        $event = TrackingEvent::create([
            'shipment_tracking_id' => $tracking->id,
            'event_id' => 'MAN-' . strtoupper(uniqid()),
            'event_type' => 'SHIPMENT',
            'event_classifier' => $request->event_classifier,
            'event_code' => 'NOTE',
            'event_date_time' => $request->event_date_time,
            'title' => $request->title,
            'description' => $request->description,
            'location_name' => $request->location_name,
            'equipment_reference' => $tracking->tracking_number,
            'is_manual' => true,
            'is_current' => false,
        ]);

        $tracking->touch();
        $freshTracking = $tracking->fresh(['events']);

        return response()->json([
            'success' => true,
            'message' => 'Manual event logged successfully.',
            'event' => $event,
            'tracking' => $freshTracking,
            'events' => $freshTracking->events,
        ]);
    }

    /**
     * Verify whether a client portal user is authorized to track a given container / shipment.
     */
    protected function authorizeClientAccess($currentUser, string $number, ?\Illuminate\Database\Eloquent\Model $shipment = null): bool
    {
        if (!$currentUser || (!$currentUser->isClient() && $currentUser->role !== 'client')) {
            return true;
        }

        $tpId = $currentUser->trade_partner_id;
        if (!$tpId) {
            return false;
        }

        if ($shipment) {
            $isAuthorized = in_array($tpId, [
                $shipment->dm_customer_id ?? null,
                $shipment->dm_shipper_id ?? null,
                $shipment->dm_consignee_id ?? null,
                $shipment->dm_notify_id ?? null,
                $shipment->dm_bill_to_id ?? null,
                $shipment->customer_id ?? null,
                $shipment->shipper_id ?? null,
                $shipment->consignee_id ?? null,
                $shipment->bill_to_id ?? null,
            ]);
            if ($isAuthorized) {
                return true;
            }
        }

        if (!$number) {
            return false;
        }

        // Check Ocean Import containers
        $hasImport = \App\Models\OceanImportContainer::where('container_no', $number)
            ->whereHas('oceanImport', function ($sq) use ($tpId) {
                $sq->where('dm_customer_id', $tpId)
                   ->orWhere('dm_shipper_id', $tpId)
                   ->orWhere('dm_consignee_id', $tpId);
            })->exists();

        if ($hasImport) {
            return true;
        }

        // Check Ocean Export containers
        $hasExport = \App\Models\OceanExportContainer::where('container_no', $number)
            ->whereHas('oceanExport', function ($sq) use ($tpId) {
                $sq->where('dm_customer_id', $tpId)
                   ->orWhere('dm_shipper_id', $tpId)
                   ->orWhere('dm_consignee_id', $tpId);
            })->exists();

        if ($hasExport) {
            return true;
        }

        // Check Master B/L numbers
        $hasImportMbl = \App\Models\OceanImport::where('mbl_no', $number)
            ->where(function ($sq) use ($tpId) {
                $sq->where('dm_customer_id', $tpId)
                   ->orWhere('dm_shipper_id', $tpId)
                   ->orWhere('dm_consignee_id', $tpId);
            })->exists();

        if ($hasImportMbl) {
            return true;
        }

        $hasExportMbl = \App\Models\OceanExport::where('mbl_no', $number)
            ->where(function ($sq) use ($tpId) {
                $sq->where('dm_customer_id', $tpId)
                   ->orWhere('dm_shipper_id', $tpId)
                   ->orWhere('dm_consignee_id', $tpId);
            })->exists();

        return (bool) $hasExportMbl;
    }
}

