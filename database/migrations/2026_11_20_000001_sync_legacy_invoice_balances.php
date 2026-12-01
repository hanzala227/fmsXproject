<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Synchronizes legacy test/uninitialized invoices where total_amount != 0, paid_amount = 0, but balance_amount was uninitialized (0.00).
     */
    public function up(): void
    {
        DB::table('invoices')
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['VOID', 'CANCELLED', 'PAID'])
            ->where('paid_amount', 0)
            ->where('balance_amount', 0)
            ->where('total_amount', '!=', 0)
            ->update([
                'balance_amount' => DB::raw('ROUND(total_amount - paid_amount, 2)')
            ]);

        DB::table('invoices')
            ->whereNull('deleted_at')
            ->where('status', 'PARTIALLY_PAID')
            ->where('balance_amount', 0)
            ->whereColumn('paid_amount', '<', 'total_amount')
            ->update([
                'balance_amount' => DB::raw('ROUND(total_amount - paid_amount, 2)')
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-time data correction; reversal is intentionally a no-op
    }
};
