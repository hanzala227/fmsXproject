<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            if (!Schema::hasColumn('roles', 'company_id')) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id')->index();
            }
        });

        if (DB::getDriverName() === 'mysql') {
            // Drop the old global unique index
            $indexes = DB::select("SHOW INDEX FROM roles WHERE Key_name = 'roles_name_guard_name_unique'");
            if (!empty($indexes)) {
                Schema::table('roles', function (Blueprint $table) {
                    $table->dropUnique('roles_name_guard_name_unique');
                });
            }

            // Add composite tenant unique index
            $tenantIndexes = DB::select("SHOW INDEX FROM roles WHERE Key_name = 'roles_company_name_guard_unique'");
            if (empty($tenantIndexes)) {
                Schema::table('roles', function (Blueprint $table) {
                    $table->unique(['company_id', 'name', 'guard_name'], 'roles_company_name_guard_unique');
                });
            }
        } else {
            try {
                Schema::table('roles', function (Blueprint $table) {
                    $table->dropUnique('roles_name_guard_name_unique');
                });
            } catch (\Throwable $e) {}

            try {
                Schema::table('roles', function (Blueprint $table) {
                    $table->unique(['company_id', 'name', 'guard_name'], 'roles_company_name_guard_unique');
                });
            } catch (\Throwable $e) {}
        }

        // Existing operational roles are assigned to default Company 1, keeping SuperAdmin global (company_id = null)
        DB::table('roles')
            ->where('name', '!=', 'SuperAdmin')
            ->whereNull('company_id')
            ->update(['company_id' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tenantIndexes = DB::select("SHOW INDEX FROM roles WHERE Key_name = 'roles_company_name_guard_unique'");
        if (!empty($tenantIndexes)) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropUnique('roles_company_name_guard_unique');
            });
        }

        $indexes = DB::select("SHOW INDEX FROM roles WHERE Key_name = 'roles_name_guard_name_unique'");
        if (empty($indexes)) {
            Schema::table('roles', function (Blueprint $table) {
                $table->unique(['name', 'guard_name'], 'roles_name_guard_name_unique');
            });
        }

        if (Schema::hasColumn('roles', 'company_id')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropColumn('company_id');
            });
        }
    }
};
