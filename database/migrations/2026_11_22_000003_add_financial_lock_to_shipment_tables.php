<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected array $tables = [
        'ocean_exports',
        'ocean_imports',
        'air_exports',
        'air_imports',
        'truck_shipments',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    if (!Schema::hasColumn($table, 'is_financially_locked')) {
                        $t->boolean('is_financially_locked')->default(false)->index();
                    }
                    if (!Schema::hasColumn($table, 'financially_locked_at')) {
                        $t->timestamp('financially_locked_at')->nullable();
                    }
                    if (!Schema::hasColumn($table, 'financially_locked_by')) {
                        $t->unsignedBigInteger('financially_locked_by')->nullable();
                    }
                    if (!Schema::hasColumn($table, 'financial_lock_override_reason')) {
                        $t->text('financial_lock_override_reason')->nullable();
                    }
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $cols = array_filter([
                        Schema::hasColumn($table, 'is_financially_locked') ? 'is_financially_locked' : null,
                        Schema::hasColumn($table, 'financially_locked_at') ? 'financially_locked_at' : null,
                        Schema::hasColumn($table, 'financially_locked_by') ? 'financially_locked_by' : null,
                        Schema::hasColumn($table, 'financial_lock_override_reason') ? 'financial_lock_override_reason' : null,
                    ]);
                    if (!empty($cols)) {
                        $t->dropColumn($cols);
                    }
                });
            }
        }
    }
};
