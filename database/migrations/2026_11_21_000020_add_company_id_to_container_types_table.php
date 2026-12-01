<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('container_types')) {
            // 1. Remove manual junk rows from testing if any (ids >= 27)
            DB::table('container_types')->whereIn('code', [
                'advv', 'jhvjhvhj', 'jhvvhj', 'jhbjh', 'ggjgjh', 'hello', 'hello33'
            ])->delete();

            // 2. Add company_id column if missing
            if (!Schema::hasColumn('container_types', 'company_id')) {
                Schema::table('container_types', function (Blueprint $table) {
                    $table->unsignedBigInteger('company_id')->nullable()->after('id')->index();
                    $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                });
            }

            // 3. Drop single-column unique constraint on code and make composite
            Schema::table('container_types', function (Blueprint $table) {
                try {
                    $table->dropUnique('container_types_code_unique');
                } catch (\Throwable $e) {}

                try {
                    $table->unique(['company_id', 'code'], 'container_types_company_code_unique');
                } catch (\Throwable $e) {}
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('container_types')) {
            Schema::table('container_types', function (Blueprint $table) {
                try {
                    $table->dropUnique('container_types_company_code_unique');
                    $table->unique('code', 'container_types_code_unique');
                } catch (\Throwable $e) {}

                if (Schema::hasColumn('container_types', 'company_id')) {
                    $table->dropForeign(['company_id']);
                    $table->dropColumn('company_id');
                }
            });
        }
    }
};
