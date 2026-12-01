<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $getIndexNames = function (string $table): array {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                return collect(DB::select("SHOW INDEXES FROM {$table}"))->pluck('Key_name')->unique()->toArray();
            }
            if ($driver === 'sqlite') {
                return collect(DB::select("PRAGMA index_list('{$table}')"))->pluck('name')->unique()->toArray();
            }
            return [];
        };

        // 1. gl_codes: drop single-column unique on gl_code and add composite unique (company_id, gl_code)
        if (Schema::hasTable('gl_codes')) {
            $existingIndexes = $getIndexNames('gl_codes');
            Schema::table('gl_codes', function (Blueprint $table) use ($existingIndexes) {
                if (in_array('gl_codes_gl_code_unique', $existingIndexes)) {
                    $table->dropUnique('gl_codes_gl_code_unique');
                }
                if (!in_array('gl_codes_company_gl_code_unique', $existingIndexes)) {
                    $table->unique(['company_id', 'gl_code'], 'gl_codes_company_gl_code_unique');
                }
            });
        }

        // 2. freight_default_values: add company_id column if not exists
        if (Schema::hasTable('freight_default_values')) {
            Schema::table('freight_default_values', function (Blueprint $table) {
                if (!Schema::hasColumn('freight_default_values', 'company_id')) {
                    $table->unsignedBigInteger('company_id')->default(1)->after('id')->index();
                }
            });
        }

        // 3. trade_partner_mappings: add company_id column if not exists
        if (Schema::hasTable('trade_partner_mappings')) {
            Schema::table('trade_partner_mappings', function (Blueprint $table) {
                if (!Schema::hasColumn('trade_partner_mappings', 'company_id')) {
                    $table->unsignedBigInteger('company_id')->default(1)->after('id')->index();
                }
            });
        }

        // 4. migration_projects: drop single-column unique on project_code and add composite unique (company_id, project_code)
        if (Schema::hasTable('migration_projects')) {
            $existingIndexes = $getIndexNames('migration_projects');
            Schema::table('migration_projects', function (Blueprint $table) use ($existingIndexes) {
                if (in_array('migration_projects_project_code_unique', $existingIndexes)) {
                    $table->dropUnique('migration_projects_project_code_unique');
                }
                if (!in_array('migration_projects_company_code_unique', $existingIndexes)) {
                    $table->unique(['company_id', 'project_code'], 'migration_projects_company_code_unique');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('gl_codes')) {
            Schema::table('gl_codes', function (Blueprint $table) {
                $table->dropUnique('gl_codes_company_gl_code_unique');
                $table->unique('gl_code', 'gl_codes_gl_code_unique');
            });
        }

        if (Schema::hasTable('freight_default_values')) {
            Schema::table('freight_default_values', function (Blueprint $table) {
                if (Schema::hasColumn('freight_default_values', 'company_id')) {
                    $table->dropColumn('company_id');
                }
            });
        }

        if (Schema::hasTable('trade_partner_mappings')) {
            Schema::table('trade_partner_mappings', function (Blueprint $table) {
                if (Schema::hasColumn('trade_partner_mappings', 'company_id')) {
                    $table->dropColumn('company_id');
                }
            });
        }

        if (Schema::hasTable('migration_projects')) {
            Schema::table('migration_projects', function (Blueprint $table) {
                $table->dropUnique('migration_projects_company_code_unique');
                $table->unique('project_code', 'migration_projects_project_code_unique');
            });
        }
    }
};
