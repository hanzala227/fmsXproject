<?php

namespace App\Traits;

use App\Models\Charge;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\ShipmentStatusLog;
use App\Models\ShipmentTracking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait GuardsShipmentDeletion
{
    /**
     * Boot the shipment deletion guard trait.
     */
    public static function bootGuardsShipmentDeletion(): void
    {
        static::deleting(function ($shipment) {
            // 1. Guard against deleting a shipment with invoiced charges or active invoices
            $hasInvoicedCharges = false;

            // Check polymorphic charges table
            if (Charge::where('chargeable_type', get_class($shipment))
                ->where('chargeable_id', $shipment->id)
                ->where('is_invoiced', 1)
                ->exists()) {
                $hasInvoicedCharges = true;
            }

            // Check module-specific charge tables if any (e.g. ocean_import_charges)
            $table = $shipment->getTable();
            $moduleChargeTable = $table . '_charges';
            if (Schema::hasTable($moduleChargeTable) && Schema::hasColumn($moduleChargeTable, 'is_invoiced')) {
                $foreignKey = Str::singular($table) . '_id';
                if (Schema::hasColumn($moduleChargeTable, $foreignKey)) {
                    if (DB::table($moduleChargeTable)->where($foreignKey, $shipment->id)->where('is_invoiced', 1)->exists()) {
                        $hasInvoicedCharges = true;
                    }
                }
            }

            // Check direct active invoices pointing to this shipment
            $hasActiveInvoices = Invoice::withoutGlobalScopes()
                ->where('invoiceable_type', get_class($shipment))
                ->where('invoiceable_id', $shipment->id)
                ->whereNotIn('status', ['VOID', 'CANCELLED'])
                ->where(function ($q) {
                    $q->whereNull('verification_status')->orWhere('verification_status', '!=', 'Cancelled');
                })
                ->exists();

            if ($hasInvoicedCharges || $hasActiveInvoices) {
                $fileNo = $shipment->file_no ?: ('#' . $shipment->id);
                throw new \Exception("Cannot delete shipment ({$fileNo}): Active invoices or billed charges exist for this shipment. Please cancel or void all associated invoices before deleting.");
            }

            // 2. Cascade cleanup of polymorphic un-invoiced child records
            Charge::where('chargeable_type', get_class($shipment))->where('chargeable_id', $shipment->id)->delete();

            if (Schema::hasTable($moduleChargeTable)) {
                $foreignKey = Str::singular($table) . '_id';
                if (Schema::hasColumn($moduleChargeTable, $foreignKey)) {
                    DB::table($moduleChargeTable)->where($foreignKey, $shipment->id)->delete();
                }
            }

            Document::where('documentable_type', get_class($shipment))->where('documentable_id', $shipment->id)->delete();
            ShipmentStatusLog::where('shipment_type', get_class($shipment))->where('shipment_id', $shipment->id)->delete();
            ShipmentTracking::where('trackable_type', get_class($shipment))->where('trackable_id', $shipment->id)->delete();
        });
    }
}
