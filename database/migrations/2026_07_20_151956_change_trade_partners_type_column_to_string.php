<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE trade_partners MODIFY COLUMN type VARCHAR(10) NOT NULL DEFAULT 'CLIENT'");
        }
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE trade_partners MODIFY COLUMN type ENUM('CLIENT','VENDOR','AGENT','CARRIER','TRUCKER','WAREHOUSE','OTHER') NOT NULL DEFAULT 'CLIENT'");
        }
    }
};
