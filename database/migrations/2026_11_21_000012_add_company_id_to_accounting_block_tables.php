<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_block_dates', function (Blueprint $table) {
            if (!Schema::hasColumn('accounting_block_dates', 'company_id')) {
                $table->unsignedBigInteger('company_id')->default(1)->after('id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $table->index('company_id');
            }
        });

        Schema::table('accounting_block_history', function (Blueprint $table) {
            if (!Schema::hasColumn('accounting_block_history', 'company_id')) {
                $table->unsignedBigInteger('company_id')->default(1)->after('id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $table->index('company_id');
            }
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE accounting_block_dates abd JOIN users u ON abd.created_by = u.id SET abd.company_id = u.company_id WHERE abd.created_by IS NOT NULL AND u.company_id IS NOT NULL");
            DB::statement("UPDATE accounting_block_history abh JOIN users u ON abh.execute_by = u.id SET abh.company_id = u.company_id WHERE abh.execute_by IS NOT NULL AND u.company_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::table('accounting_block_history', function (Blueprint $table) {
            if (Schema::hasColumn('accounting_block_history', 'company_id')) {
                if (DB::getDriverName() === 'mysql') {
                    $table->dropForeign(['company_id']);
                }
                $table->dropColumn('company_id');
            }
        });

        Schema::table('accounting_block_dates', function (Blueprint $table) {
            if (Schema::hasColumn('accounting_block_dates', 'company_id')) {
                if (DB::getDriverName() === 'mysql') {
                    $table->dropForeign(['company_id']);
                }
                $table->dropColumn('company_id');
            }
        });
    }
};
