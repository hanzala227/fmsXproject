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
        if (!Schema::hasTable('fuel_surcharges')) {
            Schema::create('fuel_surcharges', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->date('effective_date')->index();
                $table->decimal('diesel_price_min', 8, 3)->default(0);
                $table->decimal('diesel_price_max', 8, 3)->default(999.999);
                $table->decimal('diesel_price_peg', 8, 3)->nullable();
                $table->decimal('fsc_percentage', 6, 2);
                $table->string('source', 50)->default('DOE_WEEKLY');
                $table->timestamps();
            });
        }

        Schema::table('truck_shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('truck_shipments', 'base_haul_rate')) {
                $table->decimal('base_haul_rate', 12, 2)->nullable()->after('is_ecommerce');
            }
            if (!Schema::hasColumn('truck_shipments', 'diesel_price')) {
                $table->decimal('diesel_price', 8, 3)->nullable()->after('base_haul_rate');
            }
            if (!Schema::hasColumn('truck_shipments', 'fsc_percentage')) {
                $table->decimal('fsc_percentage', 6, 2)->nullable()->after('diesel_price');
            }
            if (!Schema::hasColumn('truck_shipments', 'fsc_amount')) {
                $table->decimal('fsc_amount', 12, 2)->nullable()->after('fsc_percentage');
            }
            if (!Schema::hasColumn('truck_shipments', 'driver_arrival_time')) {
                $table->dateTime('driver_arrival_time')->nullable()->after('fsc_amount');
            }
            if (!Schema::hasColumn('truck_shipments', 'driver_departure_time')) {
                $table->dateTime('driver_departure_time')->nullable()->after('driver_arrival_time');
            }
            if (!Schema::hasColumn('truck_shipments', 'detention_hours')) {
                $table->decimal('detention_hours', 8, 2)->default(0)->after('driver_departure_time');
            }
            if (!Schema::hasColumn('truck_shipments', 'detention_ar_amount')) {
                $table->decimal('detention_ar_amount', 12, 2)->default(0)->after('detention_hours');
            }
            if (!Schema::hasColumn('truck_shipments', 'detention_ap_amount')) {
                $table->decimal('detention_ap_amount', 12, 2)->default(0)->after('detention_ar_amount');
            }
        });

        Schema::table('warehouse_shippings', function (Blueprint $table) {
            if (!Schema::hasColumn('warehouse_shippings', 'storage_invoice_id')) {
                $table->unsignedBigInteger('storage_invoice_id')->nullable()->after('items_data');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('warehouse_shippings', function (Blueprint $table) {
            if (Schema::hasColumn('warehouse_shippings', 'storage_invoice_id')) {
                $table->dropColumn('storage_invoice_id');
            }
        });

        Schema::table('truck_shipments', function (Blueprint $table) {
            $cols = [
                'base_haul_rate', 'diesel_price', 'fsc_percentage', 'fsc_amount',
                'driver_arrival_time', 'driver_departure_time', 'detention_hours',
                'detention_ar_amount', 'detention_ap_amount'
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('truck_shipments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('fuel_surcharges');
    }
};
