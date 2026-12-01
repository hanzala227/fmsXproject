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
        // 1. Hazmat details table for dangerous goods (Task 8.1)
        if (!Schema::hasTable('hazmat_details')) {
            Schema::create('hazmat_details', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->string('hazmatable_type', 100)->nullable()->index();
                $table->unsignedBigInteger('hazmatable_id')->nullable()->index();
                $table->string('un_number', 20); // e.g. UN 3481, UN 1263
                $table->string('class_division', 20); // e.g. Class 9, Class 3
                $table->string('proper_shipping_name', 255);
                $table->string('packing_group', 10)->nullable(); // I, II, III
                $table->decimal('flash_point', 6, 2)->nullable();
                $table->string('packing_instruction', 50)->nullable(); // e.g. 966
                $table->string('aircraft_type', 50)->default('PASSENGER_AND_CARGO'); // or CARGO_AIRCRAFT_ONLY
                $table->string('quantity_and_type_of_packing', 255)->nullable();
                $table->string('authorization', 100)->nullable();
                $table->string('shipper_declaration_signed_by', 150)->nullable();
                $table->string('emergency_contact_phone', 50)->nullable();
                $table->timestamps();
            });
        }

        // 2. Add Sanctions screening columns to trade_partners (Task 8.2)
        Schema::table('trade_partners', function (Blueprint $table) {
            if (!Schema::hasColumn('trade_partners', 'is_sanctioned')) {
                $table->boolean('is_sanctioned')->default(false)->after('status');
            }
            if (!Schema::hasColumn('trade_partners', 'sanctions_status')) {
                $table->string('sanctions_status', 50)->default('CLEARED')->after('is_sanctioned');
            }
            if (!Schema::hasColumn('trade_partners', 'sanctions_match_details')) {
                $table->text('sanctions_match_details')->nullable()->after('sanctions_status');
            }
        });

        // 3. CBP Formal Entry table for Form 7501 & Form 3461 (Task 8.4)
        if (!Schema::hasTable('cbp_formal_entries')) {
            Schema::create('cbp_formal_entries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->string('entry_no', 30)->unique(); // Form 7501 Entry Number
                $table->string('entry_type', 10)->default('01'); // 01 Consumption, 11 Bonded
                $table->string('form_type', 20)->default('7501'); // 7501 or 3461
                $table->string('importer_of_record_no', 50);
                $table->string('port_of_entry', 20)->default('USLAX');
                $table->date('entry_date');
                $table->string('hts_code', 30);
                $table->decimal('entered_value_cif', 14, 2);
                $table->decimal('duty_rate_percent', 6, 4)->default(0);
                $table->decimal('duty_amount', 14, 2)->default(0);
                $table->decimal('mpf_amount', 14, 2)->default(0);
                $table->decimal('hmf_amount', 14, 2)->default(0);
                $table->decimal('total_customs_due', 14, 2)->default(0);
                $table->string('status', 30)->default('DRAFT'); // DRAFT, SUBMITTED, RELEASED, LIQUIDATED
                $table->string('ace_release_status', 50)->nullable(); // 1C RELEASE PERMITTED
                $table->unsignedBigInteger('ocean_import_id')->nullable();
                $table->unsignedBigInteger('air_import_id')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cbp_formal_entries');

        Schema::table('trade_partners', function (Blueprint $table) {
            if (Schema::hasColumn('trade_partners', 'sanctions_match_details')) {
                $table->dropColumn('sanctions_match_details');
            }
            if (Schema::hasColumn('trade_partners', 'sanctions_status')) {
                $table->dropColumn('sanctions_status');
            }
            if (Schema::hasColumn('trade_partners', 'is_sanctioned')) {
                $table->dropColumn('is_sanctioned');
            }
        });

        Schema::dropIfExists('hazmat_details');
    }
};
