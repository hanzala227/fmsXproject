<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('edi_transmissions')) {
            Schema::create('edi_transmissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

                $table->string('shipment_type', 100)->nullable();
                $table->unsignedBigInteger('shipment_id')->nullable();
                $table->string('message_type', 30); // IFTMIN, VERMAS, FWB, FHL
                $table->string('control_reference', 64)->nullable();
                $table->string('file_name', 255);
                $table->string('carrier_scac', 20)->default('GENU');
                $table->string('protocol', 30)->default('SFTP'); // SFTP, AS2, EMAIL, LOCAL_GATEWAY
                $table->string('status', 30)->default('QUEUED'); // QUEUED, TRANSMITTING, DELIVERED, FAILED, ACKNOWLEDGED
                $table->string('ack_code', 30)->nullable(); // APERAK, CONTRL, FMA, FNA
                $table->text('payload_preview')->nullable();
                $table->string('file_path')->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->text('error_message')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'status']);
                $table->index(['shipment_type', 'shipment_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('edi_transmissions');
    }
};
