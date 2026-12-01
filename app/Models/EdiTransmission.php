<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EdiTransmission extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'user_id',
        'shipment_type',
        'shipment_id',
        'message_type',
        'control_reference',
        'file_name',
        'carrier_scac',
        'protocol',
        'status',
        'ack_code',
        'payload_preview',
        'file_path',
        'dispatched_at',
        'acknowledged_at',
        'error_message',
    ];

    protected $casts = [
        'dispatched_at'   => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
