<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('air_bookings', function (Blueprint $table) {
            $table->dropUnique('air_bookings_booking_no_unique');
            $table->unique(['company_id', 'booking_no'], 'air_bookings_company_booking_no_unique');
        });

        Schema::table('ocean_bookings', function (Blueprint $table) {
            $table->dropUnique('ocean_bookings_booking_no_unique');
            $table->unique(['company_id', 'booking_no'], 'ocean_bookings_company_booking_no_unique');
        });

        Schema::table('air_export_hbls', function (Blueprint $table) {
            $table->dropUnique('air_export_hbls_hawb_no_unique');
            $table->unique(['company_id', 'hawb_no'], 'air_export_hbls_company_hawb_no_unique');
        });

        Schema::table('air_import_hbls', function (Blueprint $table) {
            $table->dropUnique('air_import_hbls_hawb_no_unique');
            $table->unique(['company_id', 'hawb_no'], 'air_import_hbls_company_hawb_no_unique');
        });

        Schema::table('ocean_export_hbls', function (Blueprint $table) {
            $table->dropUnique('ocean_export_hbls_hbl_no_unique');
            $table->unique(['company_id', 'hbl_no'], 'ocean_export_hbls_company_hbl_no_unique');
        });

        Schema::table('ocean_import_hbls', function (Blueprint $table) {
            $table->dropUnique('ocean_import_hbls_hbl_no_unique');
            $table->unique(['company_id', 'hbl_no'], 'ocean_import_hbls_company_hbl_no_unique');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropUnique('quotations_quote_no_unique');
            $table->unique(['company_id', 'quote_no'], 'quotations_company_quote_no_unique');
        });

        Schema::table('warehouse_receipts', function (Blueprint $table) {
            $table->dropUnique('warehouse_receipts_receipt_no_unique');
            $table->unique(['company_id', 'receipt_no'], 'warehouse_receipts_company_receipt_no_unique');
        });

        Schema::table('warehouse_shippings', function (Blueprint $table) {
            $table->dropUnique('warehouse_shippings_shipping_no_unique');
            $table->unique(['company_id', 'shipping_no'], 'warehouse_shippings_company_shipping_no_unique');
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropUnique('work_orders_work_order_no_unique');
            $table->unique(['company_id', 'work_order_no'], 'work_orders_company_work_order_no_unique');
        });

        Schema::table('hbl_templates', function (Blueprint $table) {
            $table->dropUnique('hbl_templates_name_unique');
            $table->unique(['company_id', 'name'], 'hbl_templates_company_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('air_bookings', function (Blueprint $table) {
            $table->dropUnique('air_bookings_company_booking_no_unique');
            $table->unique('booking_no', 'air_bookings_booking_no_unique');
        });

        Schema::table('ocean_bookings', function (Blueprint $table) {
            $table->dropUnique('ocean_bookings_company_booking_no_unique');
            $table->unique('booking_no', 'ocean_bookings_booking_no_unique');
        });

        Schema::table('air_export_hbls', function (Blueprint $table) {
            $table->dropUnique('air_export_hbls_company_hawb_no_unique');
            $table->unique('hawb_no', 'air_export_hbls_hawb_no_unique');
        });

        Schema::table('air_import_hbls', function (Blueprint $table) {
            $table->dropUnique('air_import_hbls_company_hawb_no_unique');
            $table->unique('hawb_no', 'air_import_hbls_hawb_no_unique');
        });

        Schema::table('ocean_export_hbls', function (Blueprint $table) {
            $table->dropUnique('ocean_export_hbls_company_hbl_no_unique');
            $table->unique('hbl_no', 'ocean_export_hbls_hbl_no_unique');
        });

        Schema::table('ocean_import_hbls', function (Blueprint $table) {
            $table->dropUnique('ocean_import_hbls_company_hbl_no_unique');
            $table->unique('hbl_no', 'ocean_import_hbls_hbl_no_unique');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropUnique('quotations_company_quote_no_unique');
            $table->unique('quote_no', 'quotations_quote_no_unique');
        });

        Schema::table('warehouse_receipts', function (Blueprint $table) {
            $table->dropUnique('warehouse_receipts_company_receipt_no_unique');
            $table->unique('receipt_no', 'warehouse_receipts_receipt_no_unique');
        });

        Schema::table('warehouse_shippings', function (Blueprint $table) {
            $table->dropUnique('warehouse_shippings_company_shipping_no_unique');
            $table->unique('shipping_no', 'warehouse_shippings_shipping_no_unique');
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropUnique('work_orders_company_work_order_no_unique');
            $table->unique('work_order_no', 'work_orders_work_order_no_unique');
        });

        Schema::table('hbl_templates', function (Blueprint $table) {
            $table->dropUnique('hbl_templates_company_name_unique');
            $table->unique('name', 'hbl_templates_name_unique');
        });
    }
};
