<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('year_end_closings', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->default(1)->after('id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');

            $table->dropUnique('year_end_closings_fiscal_year_action_unique');
            $table->unique(['company_id', 'fiscal_year', 'action'], 'year_end_closings_company_fiscal_year_action_unique');
        });
    }

    public function down(): void
    {
        Schema::table('year_end_closings', function (Blueprint $table) {
            $table->dropUnique('year_end_closings_company_fiscal_year_action_unique');
            $table->unique(['fiscal_year', 'action'], 'year_end_closings_fiscal_year_action_unique');
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
