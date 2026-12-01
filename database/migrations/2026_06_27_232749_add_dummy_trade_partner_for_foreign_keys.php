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
        $now = now()->toDateTimeString();

        // Create a dummy trade partner with ID 0 for foreign key references
        DB::table('trade_partners')->insertOrIgnore([
            'id' => 0, 'name' => '* Unassigned *', 'type' => 'UN',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('users')->insertOrIgnore([
            'id' => 0, 'name' => '* Unassigned *', 'email' => 'unassigned@example.com',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        
        // Update NULL foreign keys to point to the dummy records (only if tables exist)
        if (Schema::hasTable('ocean_exports')) {
            DB::table('ocean_exports')->whereNull('dm_customer_id')->update(['dm_customer_id' => 0]);
            DB::table('ocean_exports')->whereNull('dm_shipper_id')->update(['dm_shipper_id' => 0]);
            DB::table('ocean_exports')->whereNull('dm_consignee_id')->update(['dm_consignee_id' => 0]);
            DB::table('ocean_exports')->whereNull('dm_notify_id')->update(['dm_notify_id' => 0]);
            DB::table('ocean_exports')->whereNull('dm_bill_to_id')->update(['dm_bill_to_id' => 0]);
            DB::table('ocean_exports')->whereNull('receipt_id')->update(['receipt_id' => 0]);
            DB::table('ocean_exports')->whereNull('trucker_id')->update(['trucker_id' => 0]);
        }

        if (Schema::hasTable('ocean_export_hbls')) {
            DB::table('ocean_export_hbls')->whereNull('customs_broker_id')->update(['customs_broker_id' => 0]);
            DB::table('ocean_export_hbls')->whereNull('delivery_location_id')->update(['delivery_location_id' => 0]);
            DB::table('ocean_export_hbls')->whereNull('referred_by_id')->update(['referred_by_id' => 0]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove the dummy records
        DB::statement('DELETE FROM trade_partners WHERE id = 0');
        DB::statement('DELETE FROM users WHERE id = 0');
    }
};
