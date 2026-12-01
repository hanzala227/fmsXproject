<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_batch_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->default(1)->after('id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->index('company_id');

            if (!Schema::hasColumn('bank_batch_logs', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('clear_check_excel_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->default(1)->after('id');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->index('company_id');

            if (!Schema::hasColumn('clear_check_excel_logs', 'bank_name')) {
                $table->string('bank_name', 200)->nullable()->after('file_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clear_check_excel_logs', function (Blueprint $table) {
            if (Schema::hasColumn('clear_check_excel_logs', 'bank_name')) {
                $table->dropColumn('bank_name');
            }
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });

        Schema::table('bank_batch_logs', function (Blueprint $table) {
            if (Schema::hasColumn('bank_batch_logs', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
