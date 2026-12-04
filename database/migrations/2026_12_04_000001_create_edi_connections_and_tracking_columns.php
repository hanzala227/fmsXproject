<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('edi_connections')) {
            Schema::create('edi_connections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120)->default('Primary EDI Aggregator');
                $table->string('provider', 50)->default('aggregator_api');
                $table->string('endpoint_url', 500)->nullable();
                $table->string('auth_type', 30)->default('bearer'); // bearer, basic, api_key_header
                $table->string('api_key_header', 80)->default('X-API-Key');
                $table->text('api_key')->nullable(); // encrypted
                $table->text('api_secret')->nullable(); // encrypted
                $table->text('webhook_secret')->nullable(); // encrypted
                $table->string('sender_id', 35)->nullable();
                $table->string('sender_qualifier', 10)->default('ZZZ');
                $table->string('receiver_id_default', 35)->nullable();
                $table->string('receiver_qualifier', 10)->default('ZZZ');
                $table->unsignedSmallInteger('timeout_seconds')->default(20);
                $table->boolean('sandbox_mode')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_tested_at')->nullable();
                $table->string('last_test_status', 30)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'is_active']);
            });
        }

        if (Schema::hasTable('edi_transmissions')) {
            Schema::table('edi_transmissions', function (Blueprint $table) {
                if (!Schema::hasColumn('edi_transmissions', 'edi_connection_id')) {
                    $table->foreignId('edi_connection_id')->nullable()->after('company_id')->constrained('edi_connections')->nullOnDelete();
                }
                if (!Schema::hasColumn('edi_transmissions', 'external_transaction_id')) {
                    $table->string('external_transaction_id', 150)->nullable()->after('control_reference')->index();
                }
                if (!Schema::hasColumn('edi_transmissions', 'http_status')) {
                    $table->unsignedSmallInteger('http_status')->nullable()->after('ack_code');
                }
                if (!Schema::hasColumn('edi_transmissions', 'response_payload')) {
                    $table->text('response_payload')->nullable()->after('file_path');
                }
                if (!Schema::hasColumn('edi_transmissions', 'ack_payload')) {
                    $table->text('ack_payload')->nullable()->after('response_payload');
                }
                if (!Schema::hasColumn('edi_transmissions', 'attempts')) {
                    $table->unsignedSmallInteger('attempts')->default(0)->after('error_message');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('edi_transmissions')) {
            Schema::table('edi_transmissions', function (Blueprint $table) {
                $cols = ['external_transaction_id', 'http_status', 'response_payload', 'ack_payload', 'attempts'];
                if (Schema::hasColumn('edi_transmissions', 'edi_connection_id')) {
                    $table->dropConstrainedForeignId('edi_connection_id');
                }
                foreach ($cols as $col) {
                    if (Schema::hasColumn('edi_transmissions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('edi_connections');
    }
};
