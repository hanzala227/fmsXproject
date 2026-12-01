<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('isf_filings')) {
            Schema::create('isf_filings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('ocean_import_id')->nullable()->constrained('ocean_imports')->nullOnDelete();
                $table->foreignId('ocean_import_hbl_id')->nullable()->constrained('ocean_import_hbls')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

                $table->string('filing_type', 20)->default('ISF-10'); // ISF-10, ISF-5
                $table->string('transaction_number', 64)->unique();
                $table->string('action_code', 10)->default('ADD'); // ADD, REPLACE, DELETE
                $table->string('status', 30)->default('DRAFT'); // DRAFT, SUBMITTED, ACCEPTED, REJECTED, AMENDED

                // Mandatory ISF 10 Elements
                $table->string('importer_of_record_no', 64)->nullable(); // EIN / IRS / SSN
                $table->string('consignee_no', 64)->nullable();
                $table->string('buyer_name')->nullable();
                $table->text('buyer_address')->nullable();
                $table->string('seller_name')->nullable();
                $table->text('seller_address')->nullable();
                $table->string('manufacturer_name')->nullable();
                $table->text('manufacturer_address')->nullable();
                $table->string('ship_to_name')->nullable();
                $table->text('ship_to_address')->nullable();
                $table->string('container_stuffing_location')->nullable();
                $table->string('consolidator_name')->nullable();
                $table->string('country_of_origin', 2)->nullable();
                $table->string('hts_code', 30)->nullable();

                // Carrier Elements
                $table->string('bill_of_lading_no', 64)->nullable();
                $table->string('carrier_scac', 10)->nullable();

                // CBP Response / Audit Tracking
                $table->string('cbp_response_code', 10)->nullable(); // 3Z, 3X, 2Y
                $table->text('cbp_response_message')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->text('internal_remarks')->nullable();

                $table->timestamps();
                $table->softDeletes();
                $table->index(['company_id', 'status']);
            });
        }

        if (!Schema::hasTable('ams_filings')) {
            Schema::create('ams_filings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('ocean_export_id')->nullable()->constrained('ocean_exports')->nullOnDelete();
                $table->foreignId('ocean_import_id')->nullable()->constrained('ocean_imports')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

                $table->string('filing_type', 20)->default('OCEAN_AMS');
                $table->string('transaction_number', 64)->unique();
                $table->string('status', 30)->default('DRAFT'); // DRAFT, SUBMITTED, ACCEPTED, HOLD, AMENDED

                $table->string('scac_code', 10)->default('GENU');
                $table->string('master_bl_no', 64);
                $table->string('house_bl_no', 64)->nullable();
                $table->string('vessel_name')->nullable();
                $table->string('voyage_no', 30)->nullable();
                $table->string('port_of_loading', 10)->nullable();
                $table->string('port_of_discharge', 10)->nullable();

                $table->integer('piece_count')->default(0);
                $table->string('piece_unit', 10)->default('CTN');
                $table->decimal('gross_weight_kg', 12, 2)->default(0);
                $table->text('cargo_description')->nullable();

                $table->json('container_numbers')->nullable();
                $table->json('seal_numbers')->nullable();

                // CBP ACE Transmission
                $table->string('cbp_status_code', 10)->nullable(); // 1A, 1B, 1C, 1H
                $table->text('cbp_response_message')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->text('internal_remarks')->nullable();

                $table->timestamps();
                $table->softDeletes();
                $table->index(['company_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ams_filings');
        Schema::dropIfExists('isf_filings');
    }
};
