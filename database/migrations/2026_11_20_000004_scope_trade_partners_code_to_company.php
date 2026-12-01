<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Scope TradePartner code uniqueness per tenant (company_id, code) instead of globally.
     */
    public function up(): void
    {
        Schema::table('trade_partners', function (Blueprint $table) {
            $table->dropUnique('trade_partners_code_unique');
            $table->unique(['company_id', 'code'], 'trade_partners_company_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trade_partners', function (Blueprint $table) {
            $table->dropUnique('trade_partners_company_code_unique');
            $table->unique('code', 'trade_partners_code_unique');
        });
    }
};
