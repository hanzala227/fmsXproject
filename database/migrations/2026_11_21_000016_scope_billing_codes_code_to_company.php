<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('billing_codes', function (Blueprint $table) {
            // Drop global unique on code
            $table->dropUnique('billing_codes_code_unique');
            // Add composite unique on (company_id, code)
            $table->unique(['company_id', 'code'], 'billing_codes_company_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_codes', function (Blueprint $table) {
            $table->dropUnique('billing_codes_company_code_unique');
            $table->unique('code', 'billing_codes_code_unique');
        });
    }
};
