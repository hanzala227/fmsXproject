<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_limit_groups', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->default(1)->after('id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');

            $table->dropUnique('credit_limit_groups_name_unique');
            $table->unique(['company_id', 'name'], 'credit_limit_groups_company_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('credit_limit_groups', function (Blueprint $table) {
            $table->dropUnique('credit_limit_groups_company_name_unique');
            $table->unique('name', 'credit_limit_groups_name_unique');
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
