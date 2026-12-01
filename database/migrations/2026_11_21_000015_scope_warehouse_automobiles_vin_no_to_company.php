<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('warehouse_automobiles', function (Blueprint $table) {
            // Drop global unique on vin_no if it exists
            $table->dropUnique('warehouse_automobiles_vin_no_unique');
            // Add composite unique on (company_id, vin_no)
            $table->unique(['company_id', 'vin_no'], 'warehouse_automobiles_company_vin_no_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('warehouse_automobiles', function (Blueprint $table) {
            $table->dropUnique('warehouse_automobiles_company_vin_no_unique');
            $table->unique('vin_no', 'warehouse_automobiles_vin_no_unique');
        });
    }
};
