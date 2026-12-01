<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class HazmatDetail extends Model
{
    protected $table = 'hazmat_details';

    protected $fillable = [
        'company_id',
        'hazmatable_type',
        'hazmatable_id',
        'un_number',
        'class_division',
        'proper_shipping_name',
        'packing_group',
        'flash_point',
        'packing_instruction',
        'aircraft_type',
        'quantity_and_type_of_packing',
        'authorization',
        'shipper_declaration_signed_by',
        'emergency_contact_phone',
    ];

    public function hazmatable(): MorphTo
    {
        return $this->morphTo();
    }
}
