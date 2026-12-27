<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('air_exports', function (Blueprint $table) {
            if (!Schema::hasColumn('air_exports', 'buying_rate_unit')) {
                $table->string('buying_rate_unit', 10)->nullable()->default('KG');
            }
            if (!Schema::hasColumn('air_exports', 'selling_rate_unit')) {
                $table->string('selling_rate_unit', 10)->nullable()->default('KG');
            }
        });

        Schema::table('air_export_hbls', function (Blueprint $table) {
            if (!Schema::hasColumn('air_export_hbls', 'acct_carrier_id')) {
                $table->foreignId('acct_carrier_id')->nullable()->constrained('trade_partners')->nullOnDelete();
            }
            if (!Schema::hasColumn('air_export_hbls', 'buying_rate_unit')) {
                $table->string('buying_rate_unit', 10)->nullable()->default('KG');
            }
            if (!Schema::hasColumn('air_export_hbls', 'selling_rate_unit')) {
                $table->string('selling_rate_unit', 10)->nullable()->default('KG');
            }
        });
    }

    public function down(): void
    {
        Schema::table('air_exports', function (Blueprint $table) {
            $cols = ['buying_rate_unit', 'selling_rate_unit'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('air_exports', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('air_export_hbls', function (Blueprint $table) {
            if (Schema::hasColumn('air_export_hbls', 'acct_carrier_id')) {
                $table->dropForeign(['acct_carrier_id']);
            }
            $cols = ['acct_carrier_id', 'buying_rate_unit', 'selling_rate_unit'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('air_export_hbls', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
