<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            // Change status from enum to string to support all form status values
            if (Schema::hasColumn('quotations', 'status')) {
                try {
                    $table->string('status', 50)->default('Draft')->change();
                } catch (\Throwable $e) {}
            }

            // Map form fields: shipping_type↔transport_mode, create_date↔quote_date, etc.
            // Add missing columns that the form sends
            if (!Schema::hasColumn('quotations', 'shipping_type')) {
                $table->string('shipping_type', 50)->nullable()->after('transport_mode');
            }
            if (!Schema::hasColumn('quotations', 'valid_date')) {
                $table->date('valid_date')->nullable()->after('quote_date');
            }
            if (!Schema::hasColumn('quotations', 'create_date')) {
                $table->date('create_date')->nullable()->after('valid_date');
            }
            if (!Schema::hasColumn('quotations', 'office_id')) {
                $table->foreignId('office_id')->nullable()->after('sales_person_id')->constrained('offices');
            }
            if (!Schema::hasColumn('quotations', 'agent_id')) {
                $table->foreignId('agent_id')->nullable()->after('office_id')->constrained('trade_partners');
            }
            if (!Schema::hasColumn('quotations', 'ship_mode')) {
                $table->string('ship_mode', 20)->nullable()->after('agent_id');
            }
            if (!Schema::hasColumn('quotations', 'service_term_origin')) {
                $table->string('service_term_origin', 10)->nullable()->after('service_term');
            }
            if (!Schema::hasColumn('quotations', 'service_term_dest')) {
                $table->string('service_term_dest', 10)->nullable()->after('service_term_origin');
            }
            if (!Schema::hasColumn('quotations', 'country_of_origin')) {
                $table->string('country_of_origin', 100)->nullable()->after('incoterms_id');
            }
            if (!Schema::hasColumn('quotations', 'op_id')) {
                $table->foreignId('op_id')->nullable()->after('sales_person_id')->constrained('users');
            }
            if (!Schema::hasColumn('quotations', 'booking_no')) {
                $table->string('booking_no', 50)->nullable()->after('op_id');
            }
            if (!Schema::hasColumn('quotations', 'po_no')) {
                $table->string('po_no', 50)->nullable()->after('booking_no');
            }
            if (!Schema::hasColumn('quotations', 'commodity')) {
                $table->string('commodity', 255)->nullable()->after('po_no');
            }
            if (!Schema::hasColumn('quotations', 'hts_code')) {
                $table->string('hts_code', 50)->nullable()->after('commodity');
            }
            if (!Schema::hasColumn('quotations', 'pkg_qty')) {
                $table->decimal('pkg_qty', 10, 2)->nullable()->after('hts_code');
            }
            if (!Schema::hasColumn('quotations', 'pkg_unit')) {
                $table->string('pkg_unit', 20)->nullable()->after('pkg_qty');
            }
            if (!Schema::hasColumn('quotations', 'weight_kg')) {
                $table->decimal('weight_kg', 10, 2)->nullable()->after('pkg_unit');
            }
            if (!Schema::hasColumn('quotations', 'weight_lb')) {
                $table->decimal('weight_lb', 10, 2)->nullable()->after('weight_kg');
            }
            if (!Schema::hasColumn('quotations', 'volume_cbm')) {
                $table->decimal('volume_cbm', 10, 4)->nullable()->after('weight_lb');
            }
            if (!Schema::hasColumn('quotations', 'volume_cft')) {
                $table->decimal('volume_cft', 10, 4)->nullable()->after('volume_cbm');
            }
            if (!Schema::hasColumn('quotations', 'description')) {
                $table->text('description')->nullable()->after('internal_remark');
            }
            if (!Schema::hasColumn('quotations', 'remark')) {
                $table->text('remark')->nullable()->after('description');
            }
            if (!Schema::hasColumn('quotations', 'contact')) {
                $table->string('contact', 100)->nullable()->after('customer_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn([
                'shipping_type', 'valid_date', 'create_date',
                'office_id', 'agent_id', 'ship_mode',
                'service_term_origin', 'service_term_dest', 'country_of_origin',
                'op_id', 'booking_no', 'po_no', 'commodity', 'hts_code',
                'pkg_qty', 'pkg_unit', 'weight_kg', 'weight_lb',
                'volume_cbm', 'volume_cft', 'description', 'remark', 'contact'
            ]);
        });
    }
};
