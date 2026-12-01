<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HblPrintPreset extends Model
{
    protected $fillable = [
        'company_id',
        'template_key',
        'preset_name',
        'offset_x_mm',
        'offset_y_mm',
        'scale_pct',
        'field_offsets',
        'is_default',
        'created_by',
    ];

    protected $casts = [
        'field_offsets' => 'array',
        'is_default'    => 'boolean',
        'offset_x_mm'   => 'float',
        'offset_y_mm'   => 'float',
        'scale_pct'     => 'float',
    ];
}
