<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\AirExport;
use App\Models\AirImport;
use App\Models\TruckShipment;
use App\Models\ActivityLog;

class ShipmentFinancialLockController extends Controller
{
    protected array $modelMap = [
        'OceanExport' => OceanExport::class,
        'OceanImport' => OceanImport::class,
        'AirExport' => AirExport::class,
        'AirImport' => AirImport::class,
        'TruckShipment' => TruckShipment::class,
    ];

    /**
     * Controller/CFO override endpoint to lock or unlock a shipment file.
     */
    public function toggle(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->canOverrideFinancialLock()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Only a Controller, CFO, or Administrator can manage financial locks.'
            ], 403);
        }

        $validated = $request->validate([
            'shipment_type' => 'required|string|in:OceanExport,OceanImport,AirExport,AirImport,TruckShipment',
            'shipment_id' => 'required|integer',
            'lock' => 'required|boolean',
            'reason' => 'nullable|string|min:5|max:1000',
        ]);

        if (!$validated['lock'] && empty($validated['reason'])) {
            return response()->json([
                'success' => false,
                'message' => 'A mandatory audit reason is required to unlock a financially locked shipment.'
            ], 422);
        }

        $companyId = $this->getCompanyId(true);
        $modelClass = $this->modelMap[$validated['shipment_type']];
        $shipment = $modelClass::where('company_id', $companyId)->findOrFail($validated['shipment_id']);

        $lockState = (bool) $validated['lock'];
        $shipment->update([
            'is_financially_locked' => $lockState,
            'financially_locked_at' => $lockState ? now() : null,
            'financially_locked_by' => $user->id,
            'financial_lock_override_reason' => $validated['reason'] ?? null,
        ]);

        ActivityLog::create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'action' => $lockState ? 'financial_lock_applied' : 'financial_lock_unlocked',
            'description' => ($lockState ? 'Financially locked' : 'Financially unlocked') . " shipment {$validated['shipment_type']} #{$shipment->id}. Reason: " . ($validated['reason'] ?? 'Normal operation'),
            'model_type' => $modelClass,
            'model_id' => $shipment->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'old_values' => ['is_financially_locked' => !$lockState],
            'new_values' => ['is_financially_locked' => $lockState, 'reason' => $validated['reason'] ?? null],
        ]);

        return response()->json([
            'success' => true,
            'message' => "Shipment has been successfully " . ($lockState ? 'financially locked' : 'unlocked') . ".",
            'is_financially_locked' => $shipment->is_financially_locked,
        ]);
    }
}
