<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class ShipmentMemoConfig extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'company_id',
        'module',
        'section',
        'field_name',
        'is_enabled',
        'order',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'order' => 'integer',
    ];
}

