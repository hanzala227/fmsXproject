<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_memo_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('shipment_memo_configs', 'company_id')) {
                $table->unsignedBigInteger('company_id')->default(1)->after('id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $table->index('company_id');
            }
        });

        // Drop the old global unique constraint
        if (DB::getDriverName() === 'mysql') {
            try {
                Schema::table('shipment_memo_configs', function (Blueprint $table) {
                    $table->dropUnique('shipment_memo_configs_module_section_field_name_unique');
                });
            } catch (\Throwable $e) {
                // Ignore if already dropped
            }
        }

        // Add composite unique index including company_id
        Schema::table('shipment_memo_configs', function (Blueprint $table) {
            $table->unique(['company_id', 'module', 'section', 'field_name'], 'smc_comp_mod_sec_fn_unique');
            $table->index(['company_id', 'module', 'section'], 'smc_comp_mod_sec_index');
        });
    }

    public function down(): void
    {
        Schema::table('shipment_memo_configs', function (Blueprint $table) {
            $table->dropUnique('smc_comp_mod_sec_fn_unique');
            $table->dropIndex('smc_comp_mod_sec_index');

            if (DB::getDriverName() === 'mysql') {
                $table->unique(['module', 'section', 'field_name']);
                $table->dropForeign(['company_id']);
            }
            $table->dropColumn('company_id');
        });
    }
};
