<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Exact legacy invoice IDs that had status IN ('POSTED', 'PAID', 'PARTIAL')
     * but had verification_status defaulted to 'Pending Verification'.
     */
    private const LEGACY_POSTED_IDS = [
        34, 35, 36, 83, 86, 89, 90, 95, 209, 210, 212, 213, 214, 215, 216, 217,
        218, 228, 230, 232, 234, 236, 237, 239, 240, 242, 243, 246, 247, 249,
        250, 602, 603, 614, 615, 624, 625, 629, 630, 631, 632, 634, 637, 638
    ];

    public function up(): void
    {
        DB::table('invoices')
            ->whereIn('id', self::LEGACY_POSTED_IDS)
            ->whereIn('status', ['POSTED', 'PAID', 'PARTIAL'])
            ->update([
                'verification_status' => 'Verified',
                'verified_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('invoices')
            ->whereIn('id', self::LEGACY_POSTED_IDS)
            ->update([
                'verification_status' => 'Pending Verification',
                'verified_at' => null,
            ]);
    }
};
