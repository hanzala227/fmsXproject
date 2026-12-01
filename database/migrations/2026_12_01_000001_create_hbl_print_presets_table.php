<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hbl_print_presets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('template_key', 64)->index();
            $table->string('preset_name', 100);
            $table->decimal('offset_x_mm', 6, 2)->default(0);
            $table->decimal('offset_y_mm', 6, 2)->default(0);
            $table->decimal('scale_pct', 5, 2)->default(100);
            $table->json('field_offsets')->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hbl_print_presets');
    }
};
