<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currency_rates', function (Blueprint $table) {
            if (!Schema::hasColumn('currency_rates', 'company_id')) {
                $table->unsignedBigInteger('company_id')->default(1)->after('id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $table->index('company_id');
                $table->index(['company_id', 'from_currency', 'to_currency', 'as_of_date'], 'cr_comp_from_to_date_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('currency_rates', function (Blueprint $table) {
            if (Schema::hasColumn('currency_rates', 'company_id')) {
                $table->dropIndex('cr_comp_from_to_date_idx');
                if (DB::getDriverName() === 'mysql') {
                    $table->dropForeign(['company_id']);
                }
                $table->dropColumn('company_id');
            }
        });
    }
};
