<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Safely purge dead, un-invoiced orphaned charge records whose parent shipments no longer exist.
     */
    public function up(): void
    {
        if (!Schema::hasTable('charges')) {
            return;
        }

        $models = [
            'App\Models\OceanExport' => 'ocean_exports',
            'App\Models\OceanImport' => 'ocean_imports',
            'App\Models\AirExport'   => 'air_exports',
            'App\Models\AirImport'   => 'air_imports',
            'App\Models\TruckShipment' => 'truck_shipments',
        ];

        foreach ($models as $class => $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            // Find dead charges: parent shipment does not exist AND (is_invoiced = 0 OR invoice does not exist)
            $deadIds = DB::table('charges')
                ->leftJoin($table, 'charges.chargeable_id', '=', "{$table}.id")
                ->leftJoin('invoices', 'charges.invoice_id', '=', 'invoices.id')
                ->where('charges.chargeable_type', $class)
                ->whereNull("{$table}.id")
                ->where(function ($q) {
                    $q->where('charges.is_invoiced', 0)
                      ->orWhereNull('invoices.id');
                })
                ->pluck('charges.id')
                ->toArray();

            if (!empty($deadIds)) {
                DB::table('charges')->whereIn('id', $deadIds)->delete();
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-time data cleanup of orphaned records; reversal is intentionally a no-op.
    }
};
