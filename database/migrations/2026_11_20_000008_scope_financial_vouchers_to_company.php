<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_payment_no_unique');
            $table->unique(['company_id', 'payment_no'], 'payments_company_payment_no_unique');
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropUnique('journal_entries_entry_no_unique');
            $table->unique(['company_id', 'entry_no'], 'journal_entries_company_entry_no_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_company_payment_no_unique');
            $table->unique('payment_no', 'payments_payment_no_unique');
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropUnique('journal_entries_company_entry_no_unique');
            $table->unique('entry_no', 'journal_entries_entry_no_unique');
        });
    }
};
