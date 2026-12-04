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
        'edi_connection_id',
        'user_id',
        'shipment_type',
        'shipment_id',
        'message_type',
        'control_reference',
        'external_transaction_id',
        'file_name',
        'carrier_scac',
        'protocol',
        'status',
        'ack_code',
        'http_status',
        'payload_preview',
        'file_path',
        'response_payload',
        'ack_payload',
        'dispatched_at',
        'acknowledged_at',
        'error_message',
        'attempts',
    ];

    protected $casts = [
        'dispatched_at'   => 'datetime',
        'acknowledged_at' => 'datetime',
        'http_status'     => 'integer',
        'attempts'        => 'integer',
    ];

    public function connection()
    {
        return $this->belongsTo(EdiConnection::class, 'edi_connection_id');
    }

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
