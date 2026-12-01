<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Refines the tagging of auto-generated Frexo TradePartner records so that
     * seeded warehouse partners created before October 2026 are not falsely labeled.
     */
    public function up(): void
    {
        DB::table('trade_partners')
            ->where('created_at', '<', '2026-10-01')
            ->where('remark', 'like', '%[AUTO_GENERATED_BY_FREXO]%')
            ->update([
                'remark' => DB::raw("TRIM(REPLACE(remark, '[AUTO_GENERATED_BY_FREXO]', ''))")
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Reversal intentionally empty to preserve clean seed partner data
    }
};
