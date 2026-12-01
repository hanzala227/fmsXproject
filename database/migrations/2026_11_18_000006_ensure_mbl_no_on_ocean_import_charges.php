<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ocean_import_charges') && !Schema::hasColumn('ocean_import_charges', 'mbl_no')) {
            Schema::table('ocean_import_charges', function (Blueprint $table) {
                $table->string('mbl_no')->nullable()->after('invoice_date');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ocean_import_charges') && Schema::hasColumn('ocean_import_charges', 'mbl_no')) {
            Schema::table('ocean_import_charges', function (Blueprint $table) {
                $table->dropColumn('mbl_no');
            });
        }
    }
};
