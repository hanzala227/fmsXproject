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
        // 1. Invoices table idempotency_key
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'idempotency_key')) {
            Schema::table('invoices', function (Blueprint $table) {
                // Drop global single-column unique index if present
                try {
                    $table->dropUnique('invoices_idempotency_key_unique');
                } catch (\Throwable $e) {}

                // Add composite unique scoped to company
                try {
                    $table->unique(['company_id', 'idempotency_key'], 'invoices_company_idempotency_key_unique');
                } catch (\Throwable $e) {}
            });
        }

        // 2. Frexo extraction runs idempotency_token
        if (Schema::hasTable('frexo_extraction_runs') && Schema::hasColumn('frexo_extraction_runs', 'idempotency_token')) {
            Schema::table('frexo_extraction_runs', function (Blueprint $table) {
                // Drop global single-column unique index if present
                try {
                    $table->dropUnique('frexo_extraction_runs_idempotency_token_unique');
                } catch (\Throwable $e) {}

                // Add composite unique scoped to company
                try {
                    $table->unique(['company_id', 'idempotency_token'], 'frexo_runs_company_idempotency_token_unique');
                } catch (\Throwable $e) {}
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'idempotency_key')) {
            Schema::table('invoices', function (Blueprint $table) {
                try {
                    $table->dropUnique('invoices_company_idempotency_key_unique');
                    $table->unique('idempotency_key', 'invoices_idempotency_key_unique');
                } catch (\Throwable $e) {}
            });
        }

        if (Schema::hasTable('frexo_extraction_runs') && Schema::hasColumn('frexo_extraction_runs', 'idempotency_token')) {
            Schema::table('frexo_extraction_runs', function (Blueprint $table) {
                try {
                    $table->dropUnique('frexo_runs_company_idempotency_token_unique');
                    $table->unique('idempotency_token', 'frexo_extraction_runs_idempotency_token_unique');
                } catch (\Throwable $e) {}
            });
        }
    }
};
