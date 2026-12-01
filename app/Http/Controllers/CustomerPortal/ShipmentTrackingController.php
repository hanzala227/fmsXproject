<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Models\OceanImport;
use App\Models\OceanExport;
use App\Models\AirImport;
use App\Models\AirExport;
use App\Models\TruckShipment;
use App\Models\ShipmentTracking;
use App\Services\Tracking\TrackingManager;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ShipmentTrackingController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $tpId = $user?->trade_partner_id;
        $companyId = $user?->company_id;

        if (!$tpId || !$companyId) {
            $shipments = new LengthAwarePaginator([], 0, 15);
            if ($request->ajax()) {
                return view('customer-portal.partials.shipment-rows', compact('shipments'));
            }
            return view('customer-portal.shipments', compact('shipments'));
        }

        $allShipments = collect();

        // 1. Ocean Import
        try {
            $oceanImports = OceanImport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'hbls'])
                ->where('company_id', $companyId)
                ->where(function ($q) use ($tpId) {
                    $q->where('dm_shipper_id', $tpId)
                      ->orWhere('dm_consignee_id', $tpId)
                      ->orWhere('dm_customer_id', $tpId)
                      ->orWhere('dm_notify_id', $tpId)
                      ->orWhere('dm_bill_to_id', $tpId);
                })->latest()->take(50)->get();

            foreach ($oceanImports as $s) {
                $s->portal_uid = 'oi-' . $s->id;
                $s->mode_label = 'Ocean Import';
                $s->origin_display = $s->portOfLoading?->name ?? ($s->pol_name ?? 'Unknown POL');
                $s->destination_display = $s->portOfDischarge?->name ?? ($s->pod_name ?? 'Unknown POD');
                $s->carrier_display = $s->vessel?->name ?? ($s->vessel_name ?? 'TBA');
                $s->voyage_display = 'Voy: ' . ($s->voyage ?? 'TBA');
                $s->hbl_no = $s->hbl_no ?: ($s->hbls?->first()?->hbl_no ?? 'TBA');
                $allShipments->push($s);
            }
        } catch (\Throwable $e) {}

        // 2. Ocean Export
        try {
            $oceanExports = OceanExport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'hbls'])
                ->where('company_id', $companyId)
                ->where(function ($q) use ($tpId) {
                    $q->where('dm_shipper_id', $tpId)
                      ->orWhere('dm_consignee_id', $tpId)
                      ->orWhere('dm_customer_id', $tpId)
                      ->orWhere('dm_notify_id', $tpId)
                      ->orWhere('dm_bill_to_id', $tpId);
                })->latest()->take(50)->get();

            foreach ($oceanExports as $s) {
                $s->portal_uid = 'oe-' . $s->id;
                $s->mode_label = 'Ocean Export';
                $s->origin_display = $s->portOfLoading?->name ?? ($s->pol_name ?? 'Unknown POL');
                $s->destination_display = $s->portOfDischarge?->name ?? ($s->pod_name ?? 'Unknown POD');
                $s->carrier_display = $s->vessel?->name ?? ($s->vessel_name ?? 'TBA');
                $s->voyage_display = 'Voy: ' . ($s->voyage ?? 'TBA');
                $s->hbl_no = $s->hbl_no ?: ($s->hbls?->first()?->hbl_no ?? 'TBA');
                $allShipments->push($s);
            }
        } catch (\Throwable $e) {}

        // 3. Air Import
        try {
            $airImports = AirImport::with(['depPort', 'dstPort', 'hbls'])
                ->where('company_id', $companyId)
                ->where(function ($q) use ($tpId) {
                    $q->where('dm_shipper_id', $tpId)
                      ->orWhere('dm_consignee_id', $tpId)
                      ->orWhere('dm_customer_id', $tpId)
                      ->orWhere('dm_notify_id', $tpId)
                      ->orWhere('dm_bill_to_id', $tpId)
                      ->orWhere('shipper_id', $tpId)
                      ->orWhere('consignee_id', $tpId)
                      ->orWhere('bill_to_id', $tpId);
                })->latest()->take(50)->get();

            foreach ($airImports as $s) {
                $s->portal_uid = 'ai-' . $s->id;
                $s->mode_label = 'Air Import';
                $s->origin_display = $s->depPort?->name ?? 'Unknown Origin';
                $s->destination_display = $s->dstPort?->name ?? 'Unknown Destination';
                $s->carrier_display = $s->flight_no ? 'Flight ' . $s->flight_no : 'Air Freight';
                $s->voyage_display = $s->awb_type ?? 'MAWB';
                $s->mbl_no = $s->mawb_no ?: ($s->mbl_no ?? 'TBA');
                $s->hbl_no = $s->hbl_no ?: ($s->hbls?->first()?->hawb_no ?? 'TBA');
                $allShipments->push($s);
            }
        } catch (\Throwable $e) {}

        // 4. Air Export
        try {
            $airExports = AirExport::with(['depPort', 'dstPort', 'hbls'])
                ->where('company_id', $companyId)
                ->where(function ($q) use ($tpId) {
                    $q->where('dm_shipper_id', $tpId)
                      ->orWhere('dm_consignee_id', $tpId)
                      ->orWhere('dm_customer_id', $tpId)
                      ->orWhere('dm_notify_id', $tpId)
                      ->orWhere('dm_bill_to_id', $tpId)
                      ->orWhere('shipper_id', $tpId)
                      ->orWhere('consignee_id', $tpId);
                })->latest()->take(50)->get();

            foreach ($airExports as $s) {
                $s->portal_uid = 'ae-' . $s->id;
                $s->mode_label = 'Air Export';
                $s->origin_display = $s->depPort?->name ?? 'Unknown Origin';
                $s->destination_display = $s->dstPort?->name ?? 'Unknown Destination';
                $s->carrier_display = $s->flight_no ? 'Flight ' . $s->flight_no : 'Air Freight';
                $s->voyage_display = $s->awb_type ?? 'MAWB';
                $s->mbl_no = $s->mawb_no ?: ($s->mbl_no ?? 'TBA');
                $s->hbl_no = $s->hbl_no ?: ($s->hbls?->first()?->hawb_no ?? 'TBA');
                $allShipments->push($s);
            }
        } catch (\Throwable $e) {}

        // 5. Truck Shipment
        try {
            $truckShipments = TruckShipment::with(['pol', 'pod'])
                ->where('company_id', $companyId)
                ->where(function ($q) use ($tpId) {
                    $q->where('customer_id', $tpId)
                      ->orWhere('shipper_id', $tpId)
                      ->orWhere('consignee_id', $tpId)
                      ->orWhere('bill_to_id', $tpId);
                })->latest()->take(50)->get();

            foreach ($truckShipments as $s) {
                $s->portal_uid = 'tk-' . $s->id;
                $s->mode_label = 'Trucking';
                $s->origin_display = $s->pol?->name ?? 'Origin Hub';
                $s->destination_display = $s->pod?->name ?? 'Destination Hub';
                $s->carrier_display = $s->truck_no ? 'Truck ' . $s->truck_no : 'Ground Transport';
                $s->voyage_display = $s->driver_name ? 'Driver: ' . $s->driver_name : 'Direct Dispatch';
                $allShipments->push($s);
            }
        } catch (\Throwable $e) {}

        // Sort all shipments combined by created_at desc
        $sorted = $allShipments->sortByDesc(fn($x) => $x->created_at ?? $x->id)->values();

        // Paginate manually
        $perPage = 15;
        $page = (int) $request->input('page', 1);
        $sliced = $sorted->slice(($page - 1) * $perPage, $perPage)->values();
        $shipments = new LengthAwarePaginator($sliced, $sorted->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        if ($request->ajax()) {
            return view('customer-portal.partials.shipment-rows', compact('shipments'));
        }

        return view('customer-portal.shipments', compact('shipments'));
    }

    public function show($id)
    {
        $user = auth()->user();
        $tpId = $user?->trade_partner_id;
        $companyId = $user?->company_id;

        if (!$tpId || !$companyId) {
            abort(404);
        }

        $shipment = null;
        $mode = null;

        // Support compound IDs (oi-1, oe-2, ai-3, ae-4, tk-5) as well as numeric fallback
        if (preg_match('/^(oi|oe|ai|ae|tk)-(\d+)$/', $id, $matches)) {
            $prefix = $matches[1];
            $realId = (int)$matches[2];
            if ($prefix === 'oi') {
                $shipment = OceanImport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'containers', 'hbls'])->where('company_id', $companyId)->find($realId);
                $mode = 'Ocean Import';
            } elseif ($prefix === 'oe') {
                $shipment = OceanExport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'containers', 'hbls'])->where('company_id', $companyId)->find($realId);
                $mode = 'Ocean Export';
            } elseif ($prefix === 'ai') {
                $shipment = AirImport::with(['depPort', 'dstPort', 'hbls'])->where('company_id', $companyId)->find($realId);
                $mode = 'Air Import';
            } elseif ($prefix === 'ae') {
                $shipment = AirExport::with(['depPort', 'dstPort', 'hbls'])->where('company_id', $companyId)->find($realId);
                $mode = 'Air Export';
            } elseif ($prefix === 'tk') {
                $shipment = TruckShipment::with(['pol', 'pod'])->where('company_id', $companyId)->find($realId);
                $mode = 'Trucking';
            }
        } elseif (is_numeric($id)) {
            $numId = (int)$id;
            $shipment = OceanImport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'containers', 'hbls'])->where('company_id', $companyId)->find($numId);
            $mode = 'Ocean Import';
            if (!$shipment) {
                $shipment = OceanExport::with(['portOfLoading', 'portOfDischarge', 'vessel', 'containers', 'hbls'])->where('company_id', $companyId)->find($numId);
                $mode = 'Ocean Export';
            }
            if (!$shipment) {
                $shipment = AirImport::with(['depPort', 'dstPort', 'hbls'])->where('company_id', $companyId)->find($numId);
                $mode = 'Air Import';
            }
            if (!$shipment) {
                $shipment = AirExport::with(['depPort', 'dstPort', 'hbls'])->where('company_id', $companyId)->find($numId);
                $mode = 'Air Export';
            }
            if (!$shipment) {
                $shipment = TruckShipment::with(['pol', 'pod'])->where('company_id', $companyId)->find($numId);
                $mode = 'Trucking';
            }
        }

        if (!$shipment) {
            abort(404);
        }

        // Verify customer trade partner authorization
        $hasAccess = in_array($tpId, [
            $shipment->dm_shipper_id ?? null,
            $shipment->dm_consignee_id ?? null,
            $shipment->dm_customer_id ?? null,
            $shipment->dm_notify_id ?? null,
            $shipment->dm_bill_to_id ?? null,
            $shipment->customer_id ?? null,
            $shipment->shipper_id ?? null,
            $shipment->consignee_id ?? null,
            $shipment->bill_to_id ?? null,
        ]);

        if (!$hasAccess) {
            abort(403);
        }

        // Standardize properties for view rendering across all modes
        $shipment->mode_label = $mode;
        if (!isset($shipment->portOfLoading) && isset($shipment->depPort)) {
            $shipment->setRelation('portOfLoading', $shipment->depPort);
        } elseif (!isset($shipment->portOfLoading) && isset($shipment->pol)) {
            $shipment->setRelation('portOfLoading', $shipment->pol);
        }

        if (!isset($shipment->portOfDischarge) && isset($shipment->dstPort)) {
            $shipment->setRelation('portOfDischarge', $shipment->dstPort);
        } elseif (!isset($shipment->portOfDischarge) && isset($shipment->pod)) {
            $shipment->setRelation('portOfDischarge', $shipment->pod);
        }

        if (empty($shipment->mbl_no) && !empty($shipment->mawb_no)) {
            $shipment->mbl_no = $shipment->mawb_no;
        }

        if (empty($shipment->hbl_no) && isset($shipment->hbls) && $shipment->hbls->isNotEmpty()) {
            $firstHbl = $shipment->hbls->first();
            $shipment->hbl_no = $firstHbl->hbl_no ?? ($firstHbl->hawb_no ?? null);
        }

        $containerNo = $shipment->containers?->first()?->container_no ?? ($shipment->mbl_no ?? null);
        $tracking = null;

        // Only attempt live API sync for Ocean shipments (ShipmentBeat is ocean-only)
        $isOcean = in_array($mode, ['Ocean Import', 'Ocean Export']);

        if ($containerNo && $isOcean) {
            try {
                $tracking = TrackingManager::syncTracking(
                    trackingNumber: $containerNo,
                    type: 'container',
                    options: [
                        'origin_name'        => $shipment->portOfLoading->name ?? null,
                        'origin_locode'      => $shipment->portOfLoading->code ?? null,
                        'destination_name'   => $shipment->portOfDischarge->name ?? null,
                        'destination_locode' => $shipment->portOfDischarge->code ?? null,
                        'vessel_name'        => $shipment->vessel->name ?? null,
                        'voyage_no'          => $shipment->voyage ?? null,
                        'etd'                => $shipment->etd ?? null,
                        'eta'                => $shipment->eta ?? null,
                    ],
                    shipment: $shipment
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('CustomerPortal tracking sync failed, falling back to DB', [
                    'tracking_number' => $containerNo,
                    'mode'            => $mode,
                    'error'           => $e->getMessage(),
                ]);

                // Fall back to database record if carrier network fails
                $tracking = ShipmentTracking::with(['events'])
                    ->where('trackable_type', get_class($shipment))
                    ->where('trackable_id', $shipment->id)
                    ->latest('last_polled_at')
                    ->first();
            }
        }

        return view('customer-portal.shipment-detail', compact('shipment', 'tracking'));
    }
}
