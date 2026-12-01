<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\TradePartner;

return new class extends Migration
{
    /**
     * Run the migrations to remediate existing cross-tenant partner linkages
     * and flag legacy auto-generated records without deleting historical references.
     */
    public function up(): void
    {
        // 1. Tag all 229 auto-generated trade partners with [AUTO_GENERATED_BY_FREXO] in remark
        if (DB::getDriverName() === 'mysql') {
            DB::table('trade_partners')
                ->whereRaw("code REGEXP '^[A-Z]{2,4}[0-9]{4}$'")
                ->where(function($q) {
                    $q->whereNull('remark')->orWhere('remark', 'not like', '%[AUTO_GENERATED_BY_FREXO]%');
                })
                ->update([
                    'remark' => DB::raw("CONCAT('[AUTO_GENERATED_BY_FREXO] ', COALESCE(remark, ''))")
                ]);
        }

        // 2. Remediate Ocean Export 136 (Company 46 carrier_id = 2 from Company 1)
        $cameron46 = TradePartner::firstOrCreate(
            ['company_id' => 46, 'name' => 'CAMERON, LYNCH AND WILLIAMS'],
            ['type' => 'CARRIER', 'code' => 'CLW-46', 'status' => 'BUSINESS']
        );
        DB::table('ocean_exports')->where('id', 136)->where('company_id', 46)->update(['carrier_id' => $cameron46->id]);

        // 3. Remediate Ocean Export 137 (Company 46 carrier_id = 273 from Company 13)
        $maersk46 = TradePartner::firstOrCreate(
            ['company_id' => 46, 'name' => 'Maersk Line'],
            ['type' => 'CARRIER', 'code' => 'MSK-46', 'status' => 'BUSINESS']
        );
        DB::table('ocean_exports')->where('id', 137)->where('company_id', 46)->update(['carrier_id' => $maersk46->id]);

        // 4. Remediate Ocean Imports 181, 182 (Company 46 carrier_id = 248 from Company 1)
        $msc46 = TradePartner::firstOrCreate(
            ['company_id' => 46, 'name' => 'MEDITERRANEAN SHIPPING COMPANY (MSC)'],
            ['type' => 'CARRIER', 'code' => 'MSC-46', 'status' => 'BUSINESS']
        );
        DB::table('ocean_imports')->whereIn('id', [181, 182])->where('company_id', 46)->update(['carrier_id' => $msc46->id]);

        // 5. Remediate Ocean Export HBL 56 (Company 1 customer_id, shipper_id, consignee_id = 369 from Company 20)
        $vanderbilt1 = TradePartner::firstOrCreate(
            ['company_id' => 1, 'name' => 'Van Der Bilt Logistics BV'],
            ['type' => 'CS', 'code' => 'VDB-01', 'status' => 'BUSINESS']
        );
        DB::table('ocean_export_hbls')->where('id', 56)->where('company_id', 1)->update([
            'customer_id' => $vanderbilt1->id,
            'shipper_id' => $vanderbilt1->id,
            'consignee_id' => $vanderbilt1->id,
        ]);
    }

    public function down(): void
    {
        // No-op for data remediation
    }
};
