<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('system_alerts')) {
            Schema::create('system_alerts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->string('type', 50)->index();
                $table->string('severity', 20)->default('HIGH')->index();
                $table->string('title');
                $table->text('message');
                $table->string('source_type')->nullable()->index();
                $table->unsignedBigInteger('source_id')->nullable()->index();
                $table->json('metadata')->nullable();
                $table->boolean('is_resolved')->default(false)->index();
                $table->timestamp('resolved_at')->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->timestamps();
            });
        }

        $containerTables = ['ocean_import_containers', 'ocean_export_containers', 'truck_shipment_containers'];
        foreach ($containerTables as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'empty_return_deadline')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dateTime('empty_return_deadline')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_alerts');

        $containerTables = ['ocean_import_containers', 'ocean_export_containers', 'truck_shipment_containers'];
        foreach ($containerTables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'empty_return_deadline')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('empty_return_deadline');
                });
            }
        }
    }
};
