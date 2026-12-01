<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('journal_entries', 'entry_type')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->string('entry_type', 20)->default('MANUAL')->after('status')->index();
            });
        }

        // Backfill existing closing entries by their description or remark
        DB::table('journal_entries')
            ->where(function ($q) {
                $q->where('description', 'LIKE', '%Year-End Closing%')
                  ->orWhere('remark', 'YEAR_END_CLOSING');
            })
            ->update(['entry_type' => 'CLOSING']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('journal_entries', 'entry_type')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropColumn('entry_type');
            });
        }
    }
};
