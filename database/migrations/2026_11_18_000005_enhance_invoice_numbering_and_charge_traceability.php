<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Modify invoices table: allow nullable invoice_no, add main_no, expand group_letter
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'main_no')) {
                $table->string('main_no', 30)->nullable()->after('invoice_no');
            }
        });

        // Use DB statement to alter column specifications safely
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE invoices MODIFY COLUMN invoice_no VARCHAR(255) NULL");
            DB::statement("ALTER TABLE invoices MODIFY COLUMN group_letter VARCHAR(10) NULL");
        }

        // Backfill main_no and group_letter for existing records matching PREFIX-NNNNNN-L
        $invoices = DB::table('invoices')->whereNotNull('invoice_no')->get(['id', 'invoice_no']);
        foreach ($invoices as $inv) {
            if (preg_match('/^([A-Z]+)-(\d{6})-([A-Z]+)$/', $inv->invoice_no, $m)) {
                DB::table('invoices')->where('id', $inv->id)->update([
                    'main_no' => $m[2],
                    'group_letter' => $m[3],
                ]);
            }
        }

        // Add Unique Indexes on invoices
        Schema::table('invoices', function (Blueprint $table) {
            // Drop older 2-column unique constraint if present to avoid index redundancy
            // Note: Schema index check or try/catch
            try {
                $table->dropUnique('invoices_company_id_invoice_no_unique');
            } catch (\Throwable $e) {
                // Ignore if not present
            }

            $table->unique(['company_id', 'document_type', 'invoice_no'], 'invoices_company_doctype_invoiceno_unique');
            $table->unique(['company_id', 'document_type', 'main_no', 'group_letter'], 'invoices_company_doctype_mainno_letter_unique');
        });

        // 2. Add charge_id to invoice_lines
        Schema::table('invoice_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('invoice_lines', 'charge_id')) {
                $table->unsignedBigInteger('charge_id')->nullable()->after('invoice_id');
                $table->foreign('charge_id', 'invoice_lines_charge_id_foreign')
                    ->references('id')
                    ->on('charges')
                    ->nullOnDelete();
            }
        });

        // 3. Add invoice_id to charges
        Schema::table('charges', function (Blueprint $table) {
            if (!Schema::hasColumn('charges', 'invoice_id')) {
                $table->unsignedBigInteger('invoice_id')->nullable()->after('id');
                $table->foreign('invoice_id', 'charges_invoice_id_foreign')
                    ->references('id')
                    ->on('invoices')
                    ->nullOnDelete();
            }
        });

        // 4. Backfill charges.invoice_id and invoice_lines.charge_id
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("
                UPDATE charges c
                INNER JOIN invoices i ON i.invoice_no = c.invoice_no AND (c.company_id IS NULL OR c.company_id = i.company_id)
                SET c.invoice_id = i.id
                WHERE c.invoice_no IS NOT NULL AND c.invoice_no != ''
            ");

            DB::statement("
                UPDATE invoice_lines il
                INNER JOIN charges c ON c.invoice_id = il.invoice_id AND c.charge_code = il.charge_code
                SET il.charge_id = c.id
                WHERE il.charge_id IS NULL
            ");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Drop foreign key and column from charges
        Schema::table('charges', function (Blueprint $table) {
            if (Schema::hasColumn('charges', 'invoice_id')) {
                $table->dropForeign('charges_invoice_id_foreign');
                $table->dropColumn('invoice_id');
            }
        });

        // 2. Drop foreign key and column from invoice_lines
        Schema::table('invoice_lines', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_lines', 'charge_id')) {
                $table->dropForeign('invoice_lines_charge_id_foreign');
                $table->dropColumn('charge_id');
            }
        });

        // 3. Revert invoices table indexes and columns
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_company_doctype_invoiceno_unique');
            $table->dropUnique('invoices_company_doctype_mainno_letter_unique');

            if (Schema::hasColumn('invoices', 'main_no')) {
                $table->dropColumn('main_no');
            }

            // Restore previous unique index
            $table->unique(['company_id', 'invoice_no'], 'invoices_company_id_invoice_no_unique');
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE invoices MODIFY COLUMN group_letter VARCHAR(2) NULL");
            DB::statement("ALTER TABLE invoices MODIFY COLUMN invoice_no VARCHAR(255) NOT NULL");
        }
    }
};
