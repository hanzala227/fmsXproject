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
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'user_id')) {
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

            $existingIndexes = $getIndexNames('users');
            Schema::table('users', function (Blueprint $table) use ($existingIndexes) {
                if (in_array('users_user_id_unique', $existingIndexes)) {
                    $table->dropUnique('users_user_id_unique');
                }
                if (!in_array('users_company_user_id_unique', $existingIndexes)) {
                    $table->unique(['company_id', 'user_id'], 'users_company_user_id_unique');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'user_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_company_user_id_unique');
                $table->unique('user_id', 'users_user_id_unique');
            });
        }
    }
};
