<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class ShipmentStatusLog extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'company_id', 'shipment_type', 'shipment_id', 'status_code', 'status_name', 
        'details', 'user_id', 'event_time'
    ];

    protected $casts = [
        'event_time' => 'datetime',
    ];

    public function shipment()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
