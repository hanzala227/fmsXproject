<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Scope shipment file_no uniqueness per tenant (company_id, file_no) instead of globally across all tables.
     */
    public function up(): void
    {
        $tables = [
            'ocean_exports',
            'ocean_imports',
            'air_exports',
            'air_imports',
            'truck_shipments',
        ];

        foreach ($tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                // Drop global unique key
                $oldIndex = "{$tableName}_file_no_unique";
                $table->dropUnique($oldIndex);

                // Add tenant-scoped composite unique key
                $newIndex = "{$tableName}_company_file_no_unique";
                $table->unique(['company_id', 'file_no'], $newIndex);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = [
            'ocean_exports',
            'ocean_imports',
            'air_exports',
            'air_imports',
            'truck_shipments',
        ];

        foreach ($tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $newIndex = "{$tableName}_company_file_no_unique";
                $table->dropUnique($newIndex);

                $oldIndex = "{$tableName}_file_no_unique";
                $table->unique('file_no', $oldIndex);
            });
        }
    }
};
