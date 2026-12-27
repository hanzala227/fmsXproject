<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('warehouse_inventory_items')) {
            return;
        }
        if (Schema::hasColumn('warehouse_inventory_items', 'held_qty')) {
            return;
        }
        Schema::table('warehouse_inventory_items', function (Blueprint $table) {
            $table->decimal('held_qty', 15, 3)->default(0)->after('allocated_qty');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('warehouse_inventory_items') && Schema::hasColumn('warehouse_inventory_items', 'held_qty')) {
            Schema::table('warehouse_inventory_items', function (Blueprint $table) {
                $table->dropColumn('held_qty');
            });
        }
    }
};
