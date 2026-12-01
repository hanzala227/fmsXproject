<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Reversibly void/cancel test outlier AP invoices created during keyboard-mash testing on 2026-10-10:
     * - ID 30 (CNY 385,597,776.24 @ 7.23 = $53,333,025.76 USD)
     * - ID 27 (CAD 18,077,202.00 @ 1.36 = $13,292,060.29 USD)
     * - ID 28 (BDT 154,776.60 @ 1.00 = $154,776.60 USD)
     */
    public function up(): void
    {
        DB::table('invoices')->whereIn('id', [27, 28, 30])->update([
            'status'              => 'VOID',
            'verification_status' => 'Cancelled',
            'cancelled_at'        => now(),
            'cancellation_reason' => 'Cancelled 2026-10-10 keyboard-mash test outlier',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('invoices')->whereIn('id', [27, 28, 30])->update([
            'status'              => 'POSTED',
            'verification_status' => 'Verified',
            'cancelled_at'        => null,
            'cancellation_reason' => null,
        ]);
    }
};
